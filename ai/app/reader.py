"""Extract the text lines of a document, with their page (or slide) number.

Files come from students, so they are read in a separate process with a time
and memory limit: a broken or malicious file cannot block the service.
"""

import json
import re
import subprocess
import sys
import textwrap
from dataclasses import dataclass
from pathlib import Path


EXTENSIONS = {".pdf", ".docx", ".pptx"}
TIMEOUT = 120  # seconds
MAX_MEMORY = 1024 * 1024 * 1024  # bytes
MAX_CHARS = 2_000_000
MAX_LINE_CHARS = 1000


class UnreadableDocument(Exception):
    """The file is broken, protected, too long to read, or has no text."""


@dataclass
class Line:
    text: str
    page: int


def read_lines(path: Path) -> list[Line]:
    try:
        result = subprocess.run(
            [sys.executable, "-m", "app.reader", str(path)],
            capture_output=True,
            timeout=TIMEOUT,
            cwd=Path(__file__).parent.parent,
        )
    except subprocess.TimeoutExpired:
        raise UnreadableDocument("reading took too long") from None
    if result.returncode != 0:
        reason = result.stderr.decode("utf-8", "replace").strip().splitlines()
        raise UnreadableDocument(reason[-1][:200] if reason else "cannot be read")

    pages = json.loads(result.stdout)
    lines = [
        Line(part, number)
        for number, page in enumerate(pages, start=1)
        for text in page.splitlines()
        if text.strip()
        for part in _split_line(text.rstrip())
    ]
    lines = drop_running_headers(lines, len(pages))
    if not lines:
        raise UnreadableDocument("no text found (scanned document?)")
    if sum(len(line.text) for line in lines) > MAX_CHARS:
        raise UnreadableDocument("too much text")
    return lines


def _split_line(text: str) -> list[str]:
    """Split very long lines (a whole Word paragraph is one line)."""
    return [text] if len(text) <= MAX_LINE_CHARS else textwrap.wrap(text, MAX_LINE_CHARS)


def drop_running_headers(lines: list[Line], page_count: int) -> list[Line]:
    """Remove headers and footers such as "My course Page 3" found on most pages."""

    def key(line: Line) -> str:
        return re.sub(r"\d+", "#", line.text.strip())

    edges: dict[str, set[int]] = {}
    for index, line in enumerate(lines):
        first = index == 0 or lines[index - 1].page != line.page
        last = index == len(lines) - 1 or lines[index + 1].page != line.page
        if first or last:
            edges.setdefault(key(line), set()).add(line.page)
    repeated = {
        text
        for text, pages in edges.items()
        if len(pages) >= 3 and len(pages) > page_count / 2
    }
    return [line for line in lines if key(line) not in repeated]


# --- Runs in the separate process -------------------------------------------


def _pdf(path: Path) -> list[str]:
    from pypdf import PdfReader

    return [page.extract_text() or "" for page in PdfReader(path).pages]


def _table(rows) -> str:
    return "\n".join(" | ".join(" ".join(c.text.split()) for c in row.cells) for row in rows)


def _docx(path: Path) -> list[str]:
    from docx import Document
    from docx.table import Table

    # Word files do not store page numbers: everything is "page 1".
    parts = [
        _table(block.rows) if isinstance(block, Table) else block.text
        for block in Document(str(path)).iter_inner_content()
    ]
    return ["\n".join(parts)]


def _pptx(path: Path) -> list[str]:
    from pptx import Presentation

    def texts(shapes):
        for shape in shapes:
            if shape.has_text_frame:
                yield shape.text_frame.text
            elif getattr(shape, "has_table", False) and shape.has_table:
                yield _table(shape.table.rows)
            elif hasattr(shape, "shapes"):  # group of shapes
                yield from texts(shape.shapes)

    slides = []
    for slide in Presentation(str(path)).slides:
        parts = list(texts(slide.shapes))
        if slide.has_notes_slide:
            parts.append(slide.notes_slide.notes_text_frame.text)
        slides.append("\n".join(parts).replace("\v", "\n"))
    return slides


def _main() -> None:
    try:
        import resource

        resource.setrlimit(resource.RLIMIT_AS, (MAX_MEMORY, MAX_MEMORY))
    except ImportError:
        pass  # not available on Windows (development only)

    path = Path(sys.argv[1])
    read = {".pdf": _pdf, ".docx": _docx, ".pptx": _pptx}[path.suffix.lower()]
    sys.stdout.buffer.write(json.dumps(read(path)).encode())


if __name__ == "__main__":
    _main()
