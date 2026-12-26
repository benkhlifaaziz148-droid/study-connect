"""Calls to Gemini, through its OpenAI-compatible endpoint."""

import os
import time

from openai import OpenAI, RateLimitError


BASE_URL = "https://generativelanguage.googleapis.com/v1beta/openai/"
CHAT_MODEL = os.getenv("AI_CHAT_MODEL") or "gemini-3.5-flash-lite"
CHUNK_MODEL = os.getenv("AI_CHUNK_MODEL") or "gemini-3.5-flash-lite"
# Changing this model means indexing every document again.
EMBEDDING_MODEL = "gemini-embedding-001"
EMBEDDING_BATCH = 50

QUOTA_WAIT = 15  # seconds between tries when the per-minute limit is reached
_client: OpenAI | None = None


def configured() -> bool:
    return bool(os.getenv("GEMINI_API_KEY"))


def client() -> OpenAI:
    global _client
    if _client is None:
        _client = OpenAI(
            api_key=os.environ["GEMINI_API_KEY"], base_url=BASE_URL, timeout=30, max_retries=1
        )
    return _client


def _with_quota(call, tries: int):
    """Run call(), waiting when the per-minute limit is reached."""
    for attempt in range(1, tries + 1):
        try:
            return call()
        except RateLimitError as error:
            # Waiting a few seconds does not help once the daily limit is used up.
            if "PerDay" in str(error.body) or attempt == tries:
                raise
            time.sleep(QUOTA_WAIT)


def complete(tries: int = 1, **request) -> str:
    response = _with_quota(lambda: client().chat.completions.create(**request), tries)
    return response.choices[0].message.content or ""


def embed(texts: list[str], tries: int = 1) -> list[list[float]]:
    vectors = []
    for start in range(0, len(texts), EMBEDDING_BATCH):
        batch = texts[start : start + EMBEDDING_BATCH]
        response = _with_quota(
            lambda: client().embeddings.create(
                model=EMBEDDING_MODEL, input=batch, encoding_format="float"
            ),
            tries,
        )
        vectors.extend(item.embedding for item in response.data)
    return vectors
