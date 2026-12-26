"""HTTP API of the AI assistant. Internal: called by Symfony only.

Symfony decides which documents a student may read, and sends their ids with
each question. This service never searches outside that list.
"""

import os
import re
from contextlib import asynccontextmanager
from pathlib import Path

from fastapi import FastAPI, HTTPException, Request, Response
from openai import OpenAIError, RateLimitError
from pydantic import BaseModel, Field

from app import gemini, reader
from app.index import Index


MAX_BYTES = 10 * 1024 * 1024  # same limit as RessourceFileStorage
PASSAGES = 8  # passages given to the model per question
SYSTEM_PROMPT = Path(__file__).with_name("system_prompt.txt").read_text(encoding="utf-8").strip()


@asynccontextmanager
async def lifespan(app: FastAPI):
    app.state.index = Index(Path(os.getenv("DATA_DIR") or "data"))
    if gemini.configured():
        app.state.index.start()
    yield


app = FastAPI(title="StudyConnect AI", lifespan=lifespan)


class DocumentIds(BaseModel):
    documents: list[int]


class Question(DocumentIds):
    question: str = Field(min_length=1, max_length=1000)


def index() -> Index:
    if not gemini.configured():
        raise HTTPException(503, "GEMINI_API_KEY is not set")
    return app.state.index


@app.get("/documents")
def statuses() -> dict[int, str]:
    """Indexing status of every known document."""
    return index().statuses()


@app.put("/documents/{document}", status_code=202)
async def add(document: int, name: str, request: Request) -> None:
    """Queue a document. The body is the file itself."""
    if Path(name).suffix.lower() not in reader.EXTENSIONS:
        raise HTTPException(415, "Unsupported format")
    content = bytearray()
    async for part in request.stream():
        content += part
        if len(content) > MAX_BYTES:
            raise HTTPException(413, "File too large")
    index().add(document, name, bytes(content))


@app.post("/documents/remove", status_code=204)
def remove(body: DocumentIds) -> Response:
    index().remove(body.documents)
    return Response(status_code=204)


@app.post("/ask")
def ask(body: Question) -> dict:
    """Answer from the given documents, or from general knowledge (then sources is empty)."""
    try:
        passages = index().search(body.question, body.documents, PASSAGES)
        context = "\n\n".join(f"[{n}] {p.text}" for n, p in enumerate(passages, start=1))
        answer = gemini.complete(
            model=gemini.CHAT_MODEL,
            messages=[
                {"role": "system", "content": SYSTEM_PROMPT},
                {
                    "role": "user",
                    "content": f"Context:\n{context or '(no passages found)'}\n\nQuestion:\n{body.question}",
                },
            ],
            max_tokens=2000,
        ).strip()
    except RateLimitError:
        raise HTTPException(429, "Gemini quota reached") from None
    except OpenAIError as error:
        raise HTTPException(502, f"Gemini error: {type(error).__name__}") from None
    if not answer:
        raise HTTPException(502, "Empty answer")

    # Models write [1], [1, 2] or [1][2]: use one form, and drop unknown numbers.
    def clean(match: re.Match) -> str:
        numbers = [int(n) for n in re.findall(r"\d+", match[0])]
        return "".join(f"[{n}]" for n in numbers if 1 <= n <= len(passages))

    answer = re.sub(r"\[\d+(?:\s*[,;]\s*\d+)*\]", clean, answer)
    cited = sorted({int(n) for n in re.findall(r"\[(\d+)\]", answer)})
    return {
        "answer": answer,
        "sources": [
            {"number": n, "document": passages[n - 1].document, "page": passages[n - 1].page}
            for n in cited
        ],
    }
