from contextlib import contextmanager
from dataclasses import dataclass
import json
import time
from typing import Any, Iterator

import psycopg

from app.chunker import DocumentChunk, chunk_document
from app.config import WorkerConfig
from app.embeddings import EmbeddingProvider, EmbeddingResult, cosine_similarity, tokenize_text


@dataclass(frozen=True)
class RetrievedChunk:
    chunk_id: int
    article_id: int
    article_slug: str
    article_title: str
    article_category: str
    chunk_index: int
    content: str
    content_hash: str
    score: float
    vector_score: float
    fts_score: float
    keyword_score: float


def _format_pgvector(vector: list[float]) -> str:
    return "[" + ",".join(f"{v:.6f}" for v in vector) + "]"


class RagRepository:
    """Transactional PostgreSQL storage via PgBouncer (transaction mode safe)."""

    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self._conn: psycopg.Connection[Any] | None = None
        self._pgvector_available: bool | None = None

    def _new_connection(self) -> psycopg.Connection[Any]:
        return psycopg.connect(
            host=self._config.db_host,
            port=self._config.db_port,
            dbname=self._config.db_name,
            user=self._config.db_user,
            password=self._config.db_password,
            # Required for PgBouncer transaction pooling (disables server-side prepared statements)
            prepare_threshold=None,
            autocommit=False,
        )

    @contextmanager
    def _open_connection(self) -> Iterator[psycopg.Connection[Any]]:
        """Short-lived PgBouncer connection safe for concurrent FastAPI threads."""
        conn = self._new_connection()
        try:
            yield conn
            conn.commit()
        except Exception:
            try:
                conn.rollback()
            except Exception:
                pass
            raise
        finally:
            try:
                conn.close()
            except Exception:
                pass

    def _connect(self) -> psycopg.Connection[Any]:
        if self._conn is None or self._conn.closed:
            self._conn = self._new_connection()
        return self._conn

    def wait_until_ready(self, retries: int = 30, delay_seconds: float = 2.0) -> None:
        for attempt in range(1, retries + 1):
            try:
                with self._open_connection() as conn:
                    with conn.cursor() as cur:
                        cur.execute("SELECT 1")
                return
            except Exception as exc:
                self.close()
                if attempt == retries:
                    raise RuntimeError(f"Database did not become ready: {exc}") from exc
                time.sleep(delay_seconds)

    def has_pgvector(self) -> bool:
        if self._pgvector_available is not None:
            return self._pgvector_available
        try:
            with self._open_connection() as conn:
                with conn.cursor() as cur:
                    cur.execute(
                        """
                        SELECT EXISTS (
                            SELECT 1
                            FROM information_schema.columns
                            WHERE table_name = 'kb_document_chunks'
                              AND column_name = 'embedding_vector'
                        )
                        """
                    )
                    row = cur.fetchone()
                    self._pgvector_available = bool(row and row[0])
        except Exception:
            self._pgvector_available = False
        return self._pgvector_available

    def check_health(self) -> dict[str, Any]:
        with self._open_connection() as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT COUNT(*), COUNT(embedding) FROM kb_document_chunks WHERE article_status = 'published'")
                total_chunks, embedded_chunks = cur.fetchone() or (0, 0)
        return {
            "connected": True,
            "pgvector_enabled": self.has_pgvector(),
            "published_chunks": int(total_chunks or 0),
            "embedded_chunks": int(embedded_chunks or 0),
        }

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
        embeddings: list[EmbeddingResult] | None = None,
    ) -> tuple[str, int]:
        use_pgvector = self.has_pgvector()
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

                for idx, chunk in enumerate(chunks):
                    emb = embeddings[idx] if embeddings and idx < len(embeddings) else None
                    metadata = {
                        "pipeline_stage": "embedded_ready_for_rag" if emb else "chunked_ready_for_embeddings",
                        "chunk_size": self._config.chunk_size,
                        "chunk_overlap": self._config.chunk_overlap,
                        "source_op": source_meta.get("op"),
                        "source_lsn": source_meta.get("lsn"),
                        "author_id": article_meta.get("author_id"),
                        "embedding_provider": emb.provider if emb else None,
                    }

                    if use_pgvector and emb is not None:
                        cur.execute(
                            """
                            INSERT INTO kb_document_chunks (
                                article_id, article_slug, article_title, article_category,
                                article_status, chunk_index, content, content_hash,
                                token_estimate, embedding, embedding_model, embedding_dimensions,
                                embedded_at, embedding_vector, last_event_id, metadata,
                                created_at, updated_at
                            )
                            VALUES (
                                %s, %s, %s, %s, %s, %s, %s, %s,
                                %s, %s::jsonb, %s, %s,
                                NOW(), %s::vector, %s, %s::jsonb,
                                NOW(), NOW()
                            )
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
                                json.dumps(emb.vector),
                                emb.model,
                                emb.dimensions,
                                _format_pgvector(emb.vector),
                                event_id,
                                json.dumps(metadata, ensure_ascii=False),
                            ),
                        )
                    else:
                        cur.execute(
                            """
                            INSERT INTO kb_document_chunks (
                                article_id, article_slug, article_title, article_category,
                                article_status, chunk_index, content, content_hash,
                                token_estimate, embedding, embedding_model, embedding_dimensions,
                                embedded_at, last_event_id, metadata, created_at, updated_at
                            )
                            VALUES (
                                %s, %s, %s, %s, %s, %s, %s, %s,
                                %s, %s::jsonb, %s, %s,
                                CASE WHEN %s::jsonb IS NOT NULL THEN NOW() ELSE NULL END,
                                %s, %s::jsonb, NOW(), NOW()
                            )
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
                                json.dumps(emb.vector) if emb else None,
                                emb.model if emb else None,
                                emb.dimensions if emb else None,
                                json.dumps(emb.vector) if emb else None,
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

    def backfill_missing_embeddings(self, embedder: EmbeddingProvider) -> int:
        """Compute and persist embeddings for any chunks that were indexed in Phase 2."""
        use_pgvector = self.has_pgvector()
        updated = 0
        with self._open_connection() as conn:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    SELECT id, article_title, content
                    FROM kb_document_chunks
                    WHERE embedding IS NULL OR embedding_model IS NULL
                    ORDER BY id ASC
                    """
                )
                rows = cur.fetchall()
                for chunk_id, title, content in rows:
                    emb = embedder.embed(f"{title}\n\n{content}")
                    if use_pgvector:
                        cur.execute(
                            """
                            UPDATE kb_document_chunks
                            SET embedding = %s::jsonb,
                                embedding_model = %s,
                                embedding_dimensions = %s,
                                embedded_at = NOW(),
                                embedding_vector = %s::vector,
                                updated_at = NOW()
                            WHERE id = %s
                            """,
                            (
                                json.dumps(emb.vector),
                                emb.model,
                                emb.dimensions,
                                _format_pgvector(emb.vector),
                                chunk_id,
                            ),
                        )
                    else:
                        cur.execute(
                            """
                            UPDATE kb_document_chunks
                            SET embedding = %s::jsonb,
                                embedding_model = %s,
                                embedding_dimensions = %s,
                                embedded_at = NOW(),
                                updated_at = NOW()
                            WHERE id = %s
                            """,
                            (
                                json.dumps(emb.vector),
                                emb.model,
                                emb.dimensions,
                                chunk_id,
                            ),
                        )
                    updated += 1
        return updated

    def reindex_published_articles(self, embedder: EmbeddingProvider) -> dict[str, int]:
        """Re-chunk and re-embed all published kb_articles into kb_document_chunks."""
        use_pgvector = self.has_pgvector()
        articles_count = 0
        chunks_count = 0

        with self._open_connection() as conn:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    SELECT id, slug, title, category, status, content, author_id
                    FROM kb_articles
                    WHERE status = 'published' AND deleted_at IS NULL
                    ORDER BY id ASC
                    """
                )
                articles = cur.fetchall()

                for article_id, slug, title, category, status, content, author_id in articles:
                    articles_count += 1
                    cur.execute("DELETE FROM kb_document_chunks WHERE article_id = %s", (article_id,))
                    chunks = chunk_document(
                        title=str(title),
                        content=str(content),
                        chunk_size=self._config.chunk_size,
                        chunk_overlap=self._config.chunk_overlap,
                    )
                    for chunk in chunks:
                        emb = embedder.embed(f"{title}\n\n{chunk.content}")
                        metadata = {
                            "pipeline_stage": "embedded_ready_for_rag",
                            "chunk_size": self._config.chunk_size,
                            "chunk_overlap": self._config.chunk_overlap,
                            "source_op": "reindex",
                            "author_id": author_id,
                            "embedding_provider": emb.provider,
                        }
                        if use_pgvector:
                            cur.execute(
                                """
                                INSERT INTO kb_document_chunks (
                                    article_id, article_slug, article_title, article_category,
                                    article_status, chunk_index, content, content_hash,
                                    token_estimate, embedding, embedding_model, embedding_dimensions,
                                    embedded_at, embedding_vector, last_event_id, metadata,
                                    created_at, updated_at
                                )
                                VALUES (
                                    %s, %s, %s, %s, %s, %s, %s, %s,
                                    %s, %s::jsonb, %s, %s,
                                    NOW(), %s::vector, %s, %s::jsonb,
                                    NOW(), NOW()
                                )
                                """,
                                (
                                    article_id,
                                    slug,
                                    title,
                                    category,
                                    status,
                                    chunk.chunk_index,
                                    chunk.content,
                                    chunk.content_hash,
                                    chunk.token_estimate,
                                    json.dumps(emb.vector),
                                    emb.model,
                                    emb.dimensions,
                                    _format_pgvector(emb.vector),
                                    f"reindex:kb_articles:{article_id}",
                                    json.dumps(metadata, ensure_ascii=False),
                                ),
                            )
                        else:
                            cur.execute(
                                """
                                INSERT INTO kb_document_chunks (
                                    article_id, article_slug, article_title, article_category,
                                    article_status, chunk_index, content, content_hash,
                                    token_estimate, embedding, embedding_model, embedding_dimensions,
                                    embedded_at, last_event_id, metadata, created_at, updated_at
                                )
                                VALUES (
                                    %s, %s, %s, %s, %s, %s, %s, %s,
                                    %s, %s::jsonb, %s, %s,
                                    NOW(), %s, %s::jsonb, NOW(), NOW()
                                )
                                """,
                                (
                                    article_id,
                                    slug,
                                    title,
                                    category,
                                    status,
                                    chunk.chunk_index,
                                    chunk.content,
                                    chunk.content_hash,
                                    chunk.token_estimate,
                                    json.dumps(emb.vector),
                                    emb.model,
                                    emb.dimensions,
                                    f"reindex:kb_articles:{article_id}",
                                    json.dumps(metadata, ensure_ascii=False),
                                ),
                            )
                        chunks_count += 1

        return {"articles_indexed": articles_count, "chunks_indexed": chunks_count}

    def hybrid_search_chunks(
        self,
        query: str,
        embedder: EmbeddingProvider,
        *,
        top_k: int = 4,
        category: str | None = None,
    ) -> tuple[list[RetrievedChunk], dict[str, Any]]:
        """Hybrid retrieval combining PostgreSQL FTS + vector cosine similarity (pgvector or JSONB)."""
        query_emb = embedder.embed(query)
        query_tokens = set(tokenize_text(query))
        use_pgvector = self.has_pgvector()

        with self._open_connection() as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT COUNT(*) FROM kb_document_chunks WHERE article_status = 'published'")
                total_published = int((cur.fetchone() or (0,))[0])

        if total_published == 0:
            self.reindex_published_articles(embedder)
        else:
            self.backfill_missing_embeddings(embedder)

        params: list[Any] = [query, query]
        where_clauses = ["article_status = 'published'"]
        if category:
            where_clauses.append("article_category = %s")
            params.append(category)

        where_sql = " AND ".join(where_clauses)

        if use_pgvector:
            sql = f"""
                SELECT
                    id, article_id, article_slug, article_title, article_category,
                    chunk_index, content, content_hash, embedding,
                    GREATEST(
                        ts_rank_cd(
                            to_tsvector('portuguese', coalesce(article_title, '') || ' ' || coalesce(content, '')),
                            plainto_tsquery('portuguese', %s)
                        ),
                        ts_rank_cd(
                            to_tsvector('simple', coalesce(article_title, '') || ' ' || coalesce(content, '')),
                            plainto_tsquery('simple', %s)
                        )
                    ) AS fts_rank,
                    CASE
                        WHEN embedding_vector IS NOT NULL
                        THEN GREATEST(0.0, 1.0 - (embedding_vector <=> %s::vector))
                        ELSE NULL
                    END AS pgvec_sim
                FROM kb_document_chunks
                WHERE {where_sql}
                LIMIT 200
            """
            query_params = [query, query, _format_pgvector(query_emb.vector)] + params[2:]
        else:
            sql = f"""
                SELECT
                    id, article_id, article_slug, article_title, article_category,
                    chunk_index, content, content_hash, embedding,
                    GREATEST(
                        ts_rank_cd(
                            to_tsvector('portuguese', coalesce(article_title, '') || ' ' || coalesce(content, '')),
                            plainto_tsquery('portuguese', %s)
                        ),
                        ts_rank_cd(
                            to_tsvector('simple', coalesce(article_title, '') || ' ' || coalesce(content, '')),
                            plainto_tsquery('simple', %s)
                        )
                    ) AS fts_rank,
                    NULL::double precision AS pgvec_sim
                FROM kb_document_chunks
                WHERE {where_sql}
                LIMIT 200
            """
            query_params = params

        with self._open_connection() as conn:
            with conn.cursor() as cur:
                cur.execute(sql, query_params)
                rows = cur.fetchall()

        max_fts = max((float(r[9] or 0.0) for r in rows), default=0.0)
        scored: list[RetrievedChunk] = []

        for row in rows:
            (
                chunk_id,
                article_id,
                article_slug,
                article_title,
                article_category,
                chunk_index,
                content,
                content_hash,
                raw_embedding,
                fts_raw,
                pgvec_sim,
            ) = row

            fts_val = float(fts_raw or 0.0)
            norm_fts = (fts_val / max_fts) if max_fts > 0.0 else 0.0

            if pgvec_sim is not None:
                vec_score = max(0.0, min(1.0, float(pgvec_sim)))
            else:
                stored_vec = raw_embedding if isinstance(raw_embedding, list) else (
                    json.loads(raw_embedding) if isinstance(raw_embedding, str) else []
                )
                vec_score = cosine_similarity(query_emb.vector, [float(x) for x in stored_vec])

            chunk_tokens = set(tokenize_text(f"{article_title} {content}"))
            keyword_score = (
                len(query_tokens & chunk_tokens) / max(1, len(query_tokens))
                if query_tokens
                else 0.0
            )

            hybrid_score = round(0.50 * vec_score + 0.30 * norm_fts + 0.20 * keyword_score, 4)

            if hybrid_score >= 0.14 or norm_fts > 0.0 or keyword_score >= 0.25:
                scored.append(
                    RetrievedChunk(
                        chunk_id=int(chunk_id),
                        article_id=int(article_id),
                        article_slug=str(article_slug),
                        article_title=str(article_title),
                        article_category=str(article_category),
                        chunk_index=int(chunk_index),
                        content=str(content),
                        content_hash=str(content_hash),
                        score=hybrid_score,
                        vector_score=round(vec_score, 4),
                        fts_score=round(norm_fts, 4),
                        keyword_score=round(keyword_score, 4),
                    )
                )

        scored.sort(key=lambda item: item.score, reverse=True)
        deduped: list[RetrievedChunk] = []
        seen_hashes: set[str] = set()
        for item in scored:
            if item.content_hash in seen_hashes:
                continue
            seen_hashes.add(item.content_hash)
            deduped.append(item)
            if len(deduped) >= max(1, min(top_k, 10)):
                break

        selected = deduped
        meta = {
            "mode": "hybrid_pgvector" if use_pgvector else "hybrid_jsonb_fts",
            "candidates_evaluated": len(rows),
            "sources_returned": len(selected),
            "embedding_provider": query_emb.provider,
            "embedding_model": query_emb.model,
        }
        return selected, meta

    def record_ai_request(
        self,
        *,
        user_id: int | None,
        ticket_id: int | None,
        action: str,
        requested_provider: str | None,
        provider: str,
        model: str,
        prompt_tokens: int,
        completion_tokens: int,
        total_tokens: int,
        cached_tokens: int,
        cache_hit: bool,
        fallback_used: bool,
        latency_ms: int,
        estimated_cost_usd: float,
        sources_count: int,
        status: str = "success",
        error_message: str | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> int:
        with self._open_connection() as conn:
            with conn.cursor() as cur:
                cur.execute(
                    """
                    INSERT INTO ai_requests (
                        user_id, ticket_id, action, requested_provider, provider, model,
                        prompt_tokens, completion_tokens, total_tokens, cached_tokens,
                        cache_hit, fallback_used, latency_ms, estimated_cost_usd,
                        sources_count, status, error_message, metadata, created_at
                    )
                    VALUES (
                        %s, %s, %s, %s, %s, %s,
                        %s, %s, %s, %s,
                        %s, %s, %s, %s,
                        %s, %s, %s, %s::jsonb, NOW()
                    )
                    RETURNING id
                    """,
                    (
                        user_id,
                        ticket_id,
                        action,
                        requested_provider,
                        provider,
                        model,
                        prompt_tokens,
                        completion_tokens,
                        total_tokens,
                        cached_tokens,
                        cache_hit,
                        fallback_used,
                        latency_ms,
                        estimated_cost_usd,
                        sources_count,
                        status,
                        error_message,
                        json.dumps(metadata or {}, ensure_ascii=False),
                    ),
                )
                row = cur.fetchone()
                return int(row[0]) if row else 0

    def close(self) -> None:
        if self._conn is not None and not self._conn.closed:
            try:
                self._conn.close()
            except Exception:
                pass
        self._conn = None
