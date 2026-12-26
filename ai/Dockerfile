# AI assistant: indexes the shared documents and answers questions about them.
# Internal service: only Symfony talks to it (no published port).
FROM python:3.13-slim AS base
WORKDIR /srv
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1 ANONYMIZED_TELEMETRY=False DATA_DIR=/data
COPY requirements*.txt ./
RUN pip install --no-cache-dir -r requirements.txt

# Test image: docker compose run --rm ai-test
FROM base AS test
RUN pip install --no-cache-dir -r requirements-dev.txt
COPY . .
CMD ["python", "-m", "pytest", "-q"]

FROM base AS prod
COPY app ./app
RUN useradd --create-home assistant && mkdir /data && chown assistant /data
USER assistant
EXPOSE 8000
# One worker: the indexing queue runs in a thread of this process.
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000"]
