from datetime import datetime, timezone
import json
import signal
import time
from typing import Any

from confluent_kafka import Consumer, KafkaError

from app.chunker import chunk_document
from app.config import WorkerConfig
from app.db import RagRepository
from app.embeddings import EmbeddingProviderFactory


def log(level: str, msg: str, **meta: Any) -> None:
    entry = {
        "ts": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
        "service": "python-rag",
        "level": level,
        "msg": msg,
        **meta,
    }
    print(json.dumps(entry, ensure_ascii=False), flush=True)


def build_event_id(payload: dict[str, Any], topic: str, partition: int, offset: int) -> str:
    source = payload.get("source") or {}
    record = payload.get("after") or payload.get("before") or {}
    record_id = record.get("id", "unknown")
    table = source.get("table") or topic
    op = payload.get("op", "unknown")
    lsn = source.get("lsn")
    tx_id = source.get("txId")
    snapshot = str(source.get("snapshot", "false"))

    if snapshot != "false" and lsn is not None:
        return f"snap:{table}:{record_id}:lsn:{lsn}"

    if lsn is not None:
        tx_part = tx_id if tx_id is not None else "none"
        return f"wal:{table}:{op}:{record_id}:lsn:{lsn}:tx:{tx_part}"

    return f"kafka:{topic}:{partition}:{offset}"


class RagCdcConsumer:
    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self._repo = RagRepository(config)
        self._embedder = EmbeddingProviderFactory.create(config)
        self._running = True

    def stop(self, *_args: Any) -> None:
        log("info", "Shutdown signal received, stopping consumer gracefully")
        self._running = False

    def run(self) -> None:
        signal.signal(signal.SIGTERM, self.stop)
        signal.signal(signal.SIGINT, self.stop)

        self._repo.wait_until_ready()

        try:
            backfilled = self._repo.backfill_missing_embeddings(self._embedder)
            if backfilled > 0:
                log(
                    "info",
                    "Backfilled embeddings for existing KB chunks",
                    chunks_updated=backfilled,
                    embedding_provider=self._embedder.name,
                    embedding_model=self._embedder.model,
                )
        except Exception as exc:
            log("warn", "Could not backfill embeddings on startup", error=str(exc))

        consumer = Consumer(
            {
                "bootstrap.servers": self._config.kafka_brokers,
                "group.id": self._config.kafka_group_id,
                "auto.offset.reset": "earliest",
                "enable.auto.commit": False,
            }
        )
        consumer.subscribe([self._config.kafka_topic])

        log(
            "info",
            "Python RAG consumer started",
            brokers=self._config.kafka_brokers,
            group_id=self._config.kafka_group_id,
            topic=self._config.kafka_topic,
            chunk_size=self._config.chunk_size,
            chunk_overlap=self._config.chunk_overlap,
            embedding_provider=self._embedder.name,
            embedding_model=self._embedder.model,
        )

        try:
            while self._running:
                msg = consumer.poll(timeout=1.0)
                if msg is None:
                    continue

                if msg.error():
                    if msg.error().code() == KafkaError._PARTITION_EOF:
                        continue
                    log("warn", "Kafka consumer error", error=str(msg.error()))
                    time.sleep(1.0)
                    continue

                raw_value = msg.value()
                if not raw_value:
                    consumer.commit(message=msg, asynchronous=False)
                    continue

                topic = msg.topic()
                partition = msg.partition()
                offset = msg.offset()

                try:
                    payload = json.loads(raw_value.decode("utf-8"))
                except Exception as exc:
                    log(
                        "error",
                        "Failed to parse JSON message",
                        topic=topic,
                        partition=partition,
                        offset=offset,
                        error=str(exc),
                    )
                    consumer.commit(message=msg, asynchronous=False)
                    continue

                try:
                    self._handle_payload(payload, topic, partition, offset)
                    consumer.commit(message=msg, asynchronous=False)
                except Exception as exc:
                    log(
                        "error",
                        "Error processing KB article CDC event (offset not committed)",
                        topic=topic,
                        partition=partition,
                        offset=offset,
                        error=str(exc),
                    )
                    time.sleep(2.0)
        finally:
            consumer.close()
            self._repo.close()
            log("info", "Python RAG consumer stopped cleanly")

    def _handle_payload(
        self, payload: dict[str, Any], topic: str, partition: int, offset: int
    ) -> None:
        event_id = build_event_id(payload, topic, partition, offset)
        op = payload.get("op", "unknown")
        source = payload.get("source") or {}
        before = payload.get("before")
        after = payload.get("after")
        record = after or before or {}
        article_id = int(record.get("id", 0))

        should_purge = (
            op == "d"
            or after is None
            or after.get("deleted_at") is not None
            or after.get("status") != "published"
        )

        chunks = []
        embeddings = []
        article_meta = None
        if not should_purge and after is not None:
            article_meta = {
                "slug": str(after.get("slug", "")),
                "title": str(after.get("title", "")),
                "category": str(after.get("category", "general")),
                "status": str(after.get("status", "draft")),
                "author_id": after.get("author_id"),
            }
            chunks = chunk_document(
                title=article_meta["title"],
                content=str(after.get("content", "")),
                chunk_size=self._config.chunk_size,
                chunk_overlap=self._config.chunk_overlap,
            )
            embeddings = [
                self._embedder.embed(f"{article_meta['title']}\n\n{chunk.content}")
                for chunk in chunks
            ]

        action, count = self._repo.apply_article_event(
            consumer_group=self._config.kafka_group_id,
            event_id=event_id,
            topic=topic,
            partition=partition,
            offset=offset,
            article_id=article_id,
            should_purge=should_purge,
            article_meta=article_meta,
            chunks=chunks,
            source_meta={"op": op, "lsn": source.get("lsn")},
            embeddings=embeddings,
        )

        log(
            "info",
            f"KB article event {action}",
            event_id=event_id,
            article_id=article_id,
            op=op,
            chunks_affected=count,
            embedding_model=self._embedder.model if embeddings else None,
            topic=topic,
            partition=partition,
            offset=offset,
        )
