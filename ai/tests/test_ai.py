"""Tests without network: Gemini is replaced by simple fakes."""

import json

import httpx
import pytest
from docx import Document
from fastapi.testclient import TestClient
from openai import APIConnectionError
from pptx import Presentation

from app import chunker, gemini, index as index_module, main, reader
from app.reader import Line


WORDS = ["symfony", "kotlin", "graphql", "secret"]


def fake_embed(texts, tries=1):
    """One dimension per known word: texts sharing a word are close."""
    return [[1.0 + 9 * text.lower().count(word) for word in WORDS] for text in texts]


def one_chunk(content):
    first = content.split("\n\n", 1)[1].split(":", 1)[0]
    return json.dumps({"chunks": [{"start": int(first), "title": "Sujet"}]})


@pytest.fixture
def api(tmp_path, monkeypatch):
    monkeypatch.setenv("GEMINI_API_KEY", "test")
    monkeypatch.setenv("DATA_DIR", str(tmp_path / "data"))
    monkeypatch.setattr(index_module.Index, "start", lambda self: None)  # tests call index_next()
    monkeypatch.setattr(gemini, "embed", fake_embed)
    seen = []

    def complete(tries=1, **request):
        content = request["messages"][1]["content"]
        if request["messages"][0]["content"] == chunker.PROMPT:
            return one_chunk(content)
        seen.append(content)
        return "Réponse [1, 9]."

    monkeypatch.setattr(gemini, "complete", complete)
    with TestClient(main.app) as client:
        client.seen = seen
        yield client


def docx(tmp_path, *paragraphs) -> bytes:
    document = Document()
    for text in paragraphs:
        document.add_paragraph(text)
    path = tmp_path / "source.docx"
    document.save(path)
    return path.read_bytes()


def add(api, tmp_path, number, text, name="cours.docx"):
    response = api.put(f"/documents/{number}", params={"name": name}, content=docx(tmp_path, text))
    assert response.status_code == 202


def test_answers_only_from_allowed_documents(api, tmp_path):
    add(api, tmp_path, 1, "Symfony est un framework PHP.")
    add(api, tmp_path, 2, "Le secret Symfony du groupe B.")
    assert api.get("/documents").json() == {"1": "en_attente", "2": "en_attente"}
    while main.app.state.index.index_next():
        pass
    assert api.get("/documents").json() == {"1": "pret", "2": "pret"}

    reply = api.post("/ask", json={"question": "secret symfony ?", "documents": [1]}).json()
    assert reply == {"answer": "Réponse [1].", "sources": [{"number": 1, "document": 1, "page": 1}]}
    assert "groupe B" not in api.seen[-1]

    reply = api.post("/ask", json={"question": "secret symfony ?", "documents": []}).json()
    assert reply["sources"] == [] and "(no passages found)" in api.seen[-1]


def test_general_knowledge_answer_has_no_source(api, monkeypatch):
    monkeypatch.setattr(gemini, "complete", lambda **request: "Paris [1].")
    reply = api.post("/ask", json={"question": "x", "documents": []}).json()
    assert reply["sources"] == [] and "[1]" not in reply["answer"]


def test_removed_documents_are_forgotten(api, tmp_path):
    add(api, tmp_path, 1, "Symfony")
    main.app.state.index.index_next()
    assert api.post("/documents/remove", json={"documents": [1, 99]}).status_code == 204
    assert api.get("/documents").json() == {}
    api.post("/ask", json={"question": "symfony", "documents": [1]})
    assert "(no passages found)" in api.seen[-1]


def test_document_removed_while_it_is_indexed_is_not_stored(api, tmp_path, monkeypatch):
    add(api, tmp_path, 1, "Symfony")
    index = main.app.state.index

    def embed_then_remove(texts, tries=1):
        index.remove([1])
        return fake_embed(texts)

    monkeypatch.setattr(gemini, "embed", embed_then_remove)
    index.index_next()
    assert index.statuses() == {} and index._chunks.count() == 0


def test_gemini_down_is_tried_again_later(api, tmp_path, monkeypatch):
    add(api, tmp_path, 1, "Symfony")
    index = main.app.state.index

    def down(texts, tries=1):
        raise APIConnectionError(request=httpx.Request("POST", "http://gemini"))

    monkeypatch.setattr(gemini, "embed", down)
    assert index.index_next() is True
    assert index.statuses() == {1: "en_attente"}
    assert index.index_next() is False  # not before RETRY_DELAY
    monkeypatch.setattr(gemini, "embed", fake_embed)
    monkeypatch.setattr(index_module.time, "time", lambda: 9e12)
    index.index_next()
    assert index.statuses() == {1: "pret"}


def test_broken_and_unsupported_files(api):
    assert api.put("/documents/1", params={"name": "a.zip"}, content=b"x").status_code == 415
    assert api.put("/documents/1", params={"name": "a.pdf"}, content=b"x" * (main.MAX_BYTES + 1)).status_code == 413
    assert api.put("/documents/1", params={"name": "../../a.pdf"}, content=b"not a pdf").status_code == 202
    main.app.state.index.index_next()
    assert api.get("/documents").json() == {"1": "illisible"}


def test_not_configured(api, monkeypatch):
    monkeypatch.delenv("GEMINI_API_KEY")
    assert api.get("/documents").status_code == 503


def test_reads_word_tables_and_slides(tmp_path):
    document = Document()
    document.add_paragraph("Avant")
    table = document.add_table(rows=1, cols=2)
    table.cell(0, 0).text, table.cell(0, 1).text = "GET", "Lire"
    document.add_paragraph("mot " * 600)
    document.save(tmp_path / "a.docx")
    lines = reader.read_lines(tmp_path / "a.docx")
    assert [line.text for line in lines[:2]] == ["Avant", "GET | Lire"]
    assert max(len(line.text) for line in lines) <= reader.MAX_LINE_CHARS

    slides = Presentation()
    for title in ("Intro", "Suite"):
        slides.slides.add_slide(slides.slide_layouts[5]).shapes.title.text = title
    slides.save(tmp_path / "a.pptx")
    assert reader.read_lines(tmp_path / "a.pptx") == [Line("Intro", 1), Line("Suite", 2)]


LINES = [Line(f"line {i} text", 1 + i // 100) for i in range(600)]


def chunks_with(monkeypatch, reply):
    monkeypatch.setattr(gemini, "complete", lambda tries=1, **r: reply(r["messages"][1]["content"]))
    return chunker.ai_chunks("doc", LINES)


def test_ai_chunks_keep_every_line_in_order(monkeypatch):
    def reply(content):
        numbers = [int(line.split(":")[0]) for line in content.split("\n\n", 1)[1].splitlines()]
        return json.dumps({"chunks": [{"start": n, "title": "t"} for n in numbers[3::40]]})

    for answer in (reply, one_chunk):
        chunks = chunks_with(monkeypatch, answer)
        assert "\n".join(c.text for c in chunks) == "\n".join(line.text for line in LINES)
        assert {c.method for c in chunks} == {"ai"}
        assert max(len(c.text) for c in chunks) <= chunker.MAX_CHUNK_CHARS


@pytest.mark.parametrize(
    "bad",
    [
        "oops",
        "[]",
        '{"chunks": []}',
        '{"chunks": [{"start": 5, "title": "a"}, {"start": 2, "title": "b"}]}',
        '{"chunks": [{"start": 0, "title": "a"}, {"start": 9999, "title": "b"}]}',
        '{"chunks": [{"start": null, "title": "a"}]}',
    ],
)
def test_unusable_ai_reply_falls_back_to_fixed_chunks(monkeypatch, bad):
    chunks = chunks_with(monkeypatch, lambda content: bad)
    assert {c.method for c in chunks} == {"fixed"}
    text = "\n".join(c.text for c in chunks)
    assert all(line.text in text for line in LINES)
