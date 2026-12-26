"""The searchable index: a queue of documents to index, and their chunks.

Documents are indexed one at a time by a background thread. The queue is kept
on disk, so a restart of the service continues where it stopped.
"""

import logging
import sqlite3
import threading
import time
from dataclasses import dataclass
from pathlib import Path

import chromadb
from openai import APIConnectionError, APIStatusError, OpenAIError

from app import chunker, gemini, reader


log = logging.getLogger("uvicorn.error")

WAITING, RUNNING, READY = "en_attente", "en_cours", "pret"
UNREADABLE, FAILED = "illisible", "erreur"

RETRY_DELAY = 600  # seconds before trying again when Gemini is unavailable
MAX_ATTEMPTS = 6
QUOTA_TRIES = 8


@dataclass
class Passage:
    document: int
    page: int
    text: str


class Index:
    def __init__(self, folder: Path) -> None:
        self.files = folder / "queue"
        self.files.mkdir(parents=True, exist_ok=True)
        self._lock = threading.Lock()  # protects the database and the chunks
        self._wake = threading.Event()
        self._db = sqlite3.connect(folder / "queue.db", check_same_thread=False)
        self._db.row_factory = sqlite3.Row
        with self._db:
            self._db.execute(
                """CREATE TABLE IF NOT EXISTS document (
                    id INTEGER PRIMARY KEY, name TEXT NOT NULL, status TEXT NOT NULL,
                    version INTEGER NOT NULL, attempts INTEGER NOT NULL DEFAULT 0,
                    not_before REAL NOT NULL DEFAULT 0)"""
            )
            # Interrupted by a restart: start again.
            self._db.execute("UPDATE document SET status = ? WHERE status = ?", (WAITING, RUNNING))
        self._chunks = chromadb.PersistentClient(path=str(folder / "chroma")).get_or_create_collection(
            "documents", embedding_function=None, configuration={"hnsw": {"space": "cosine"}}
        )

    # --- Documents ----------------------------------------------------------

    def add(self, document: int, name: str, content: bytes) -> None:
        """Queue a document. Replaces its previous version, if any."""
        version = time.time_ns()
        with self._lock, self._db:
            self._file(document, name).write_bytes(content)
            self._db.execute(
                "REPLACE INTO document (id, name, status, version) VALUES (?, ?, ?, ?)",
                (document, name, WAITING, version),
            )
        self._wake.set()

    def remove(self, documents: list[int]) -> None:
        with self._lock, self._db:
            for document in documents:
                row = self._db.execute("SELECT name FROM document WHERE id = ?", (document,)).fetchone()
                if row:
                    self._file(document, row["name"]).unlink(missing_ok=True)
                self._db.execute("DELETE FROM document WHERE id = ?", (document,))
                self._chunks.delete(where={"document": document})

    def statuses(self) -> dict[int, str]:
        with self._lock:
            return {row["id"]: row["status"] for row in self._db.execute("SELECT id, status FROM document")}

    def search(self, question: str, documents: list[int], limit: int) -> list[Passage]:
        """Return the closest passages, ONLY from the given documents."""
        if not documents:
            return []
        vector = gemini.embed([question])[0]
        with self._lock:
            found = self._chunks.query(
                query_embeddings=[vector], n_results=limit, where={"document": {"$in": documents}}
            )
        return [
            Passage(metadata["document"], metadata["page"], text)
            for metadata, text in zip(found["metadatas"][0], found["documents"][0])
        ]

    # --- Background thread --------------------------------------------------

    def start(self) -> None:
        threading.Thread(target=self._run, name="indexing", daemon=True).start()

    def _run(self) -> None:
        while True:
            try:
                if not self.index_next():
                    self._wake.wait(timeout=30)
                    self._wake.clear()
            except Exception:
                log.exception("Indexing thread")
                time.sleep(5)

    def index_next(self) -> bool:
        """Index one waiting document. Return False if there is none."""
        with self._lock, self._db:
            row = self._db.execute(
                "SELECT * FROM document WHERE status = ? AND not_before <= ? ORDER BY version LIMIT 1",
                (WAITING, time.time()),
            ).fetchone()
            if row is None:
                return False
            self._db.execute("UPDATE document SET status = ? WHERE id = ?", (RUNNING, row["id"]))

        try:
            lines = reader.read_lines(self._file(row["id"], row["name"]))
            chunks = chunker.ai_chunks(row["name"], lines)
            # The first line tells the search which document and topic this is.
            texts = [f"[{row['name']}] {chunk.title}".strip() + f"\n{chunk.text}" for chunk in chunks]
            vectors = gemini.embed(texts, tries=QUOTA_TRIES)
        except reader.UnreadableDocument as error:
            log.warning("Document %d: %s", row["id"], error)
            self._finish(row, UNREADABLE)
        except OpenAIError as error:
            log.warning("Document %d, attempt %d: %s", row["id"], row["attempts"] + 1, str(error)[:200])
            temporary = isinstance(error, APIConnectionError) or (
                isinstance(error, APIStatusError) and error.status_code in (408, 429, 500, 502, 503, 504)
            )
            if temporary and row["attempts"] + 1 < MAX_ATTEMPTS:
                self._retry_later(row)
            else:
                self._finish(row, FAILED)
        except Exception:
            log.exception("Document %d", row["id"])
            self._finish(row, FAILED)
        else:
            self._finish(row, READY, chunks, texts, vectors)
            log.info("Document %d: %d chunks (%s)", row["id"], len(chunks), chunks[0].method)
        return True

    def _finish(self, row, status: str, chunks=(), texts=(), vectors=()) -> None:
        with self._lock, self._db:
            if not self._is_current(row):
                return  # deleted or replaced while it was being indexed
            self._chunks.delete(where={"document": row["id"]})
            if chunks:
                self._chunks.add(
                    ids=[f"{row['id']}-{number}" for number in range(len(chunks))],
                    embeddings=vectors,
                    documents=texts,
                    metadatas=[{"document": row["id"], "page": c.page, "method": c.method} for c in chunks],
                )
            self._db.execute("UPDATE document SET status = ? WHERE id = ?", (status, row["id"]))
            self._file(row["id"], row["name"]).unlink(missing_ok=True)

    def _retry_later(self, row) -> None:
        with self._lock, self._db:
            if self._is_current(row):
                self._db.execute(
                    "UPDATE document SET status = ?, attempts = attempts + 1, not_before = ? WHERE id = ?",
                    (WAITING, time.time() + RETRY_DELAY, row["id"]),
                )

    def _is_current(self, row) -> bool:
        current = self._db.execute("SELECT version FROM document WHERE id = ?", (row["id"],)).fetchone()
        return current is not None and current["version"] == row["version"]

    def _file(self, document: int, name: str) -> Path:
        # Never use the student's file name as a path: only its (checked) extension.
        return self.files / f"{document}{Path(name).suffix.lower()}"
