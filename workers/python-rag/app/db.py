import json
import time
from typing import Any

import psycopg

from app.chunker import DocumentChunk
from app.config import WorkerConfig


class RagRepository:
    """Transactional PostgreSQL storage via PgBouncer (transaction mode safe)."""

    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self._conn: psycopg.Connection[Any] | None = None

    def _connect(self) -> psycopg.Connection[Any]:
        if self._conn is None or self._conn.closed:
            self._conn = psycopg.connect(
                host=self._config.db_host,
                port=self._config.db_port,
                dbname=self._config.db_name,
                user=self._config.db_user,
                password=self._config.db_password,
                # Required for PgBouncer transaction pooling (disables server-side prepared statements)
                prepare_threshold=None,
                autocommit=False,
            )
        return self._conn

    def wait_until_ready(self, retries: int = 30, delay_seconds: float = 2.0) -> None:
        for attempt in range(1, retries + 1):
            try:
                conn = self._connect()
                with conn.cursor() as cur:
                    cur.execute("SELECT 1")
                conn.commit()
                return
            except Exception as exc:
                self.close()
                if attempt == retries:
                    raise RuntimeError(f"Database did not become ready: {exc}") from exc
                time.sleep(delay_seconds)

    def apply_article_event(
        self,
        *,
        consumer_group: str,
        event_id: str,
        topic: str,
        partition: int,
        offset: int,
        article_id: int,
        should_purge: bool,
        article_meta: dict[str, Any] | None,
        chunks: list[DocumentChunk],
        source_meta: dict[str, Any],
    ) -> tuple[str, int]:
        conn = self._connect()
        try:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    INSERT INTO processed_events (
                        consumer_group, event_id, topic, partition, "offset", processed_at
                    )
                    VALUES (%s, %s, %s, %s, %s, NOW())
                    ON CONFLICT (consumer_group, event_id) DO NOTHING
                    RETURNING id
                    """,
                    (consumer_group, event_id, topic, partition, offset),
                )
                if cur.fetchone() is None:
                    conn.commit()
                    return ("skipped", 0)

                cur.execute(
                    "DELETE FROM kb_document_chunks WHERE article_id = %s",
                    (article_id,),
                )
                deleted_count = cur.rowcount

                if should_purge or not article_meta:
                    conn.commit()
                    return ("purged", deleted_count)

                for chunk in chunks:
                    metadata = {
                        "pipeline_stage": "chunked_ready_for_embeddings",
                        "chunk_size": self._config.chunk_size,
                        "chunk_overlap": self._config.chunk_overlap,
                        "source_op": source_meta.get("op"),
                        "source_lsn": source_meta.get("lsn"),
                        "author_id": article_meta.get("author_id"),
                    }
                    cur.execute(
                        """
                        INSERT INTO kb_document_chunks (
                            article_id, article_slug, article_title, article_category,
                            article_status, chunk_index, content, content_hash,
                            token_estimate, last_event_id, metadata, created_at, updated_at
                        )
                        VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s::jsonb, NOW(), NOW())
                        """,
                        (
                            article_id,
                            article_meta["slug"],
                            article_meta["title"],
                            article_meta["category"],
                            article_meta["status"],
                            chunk.chunk_index,
                            chunk.content,
                            chunk.content_hash,
                            chunk.token_estimate,
                            event_id,
                            json.dumps(metadata, ensure_ascii=False),
                        ),
                    )

            conn.commit()
            return ("indexed", len(chunks))
        except Exception:
            try:
                conn.rollback()
            except Exception:
                pass
            self.close()
            raise

    def close(self) -> None:
        if self._conn is not None and not self._conn.closed:
            try:
                self._conn.close()
            except Exception:
                pass
        self._conn = None
