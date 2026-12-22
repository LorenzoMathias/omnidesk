import time
from typing import Any

from app.config import WorkerConfig
from app.db import RagRepository, RetrievedChunk
from app.embeddings import EmbeddingProvider, EmbeddingProviderFactory
from app.finops import CachedAnswer, PromptCache
from app.llm import ChatMessage, LLMProviderRegistry
from app.telemetry import get_tracer

_tracer = get_tracer("omnidesk.rag")


SYSTEM_PROMPT_ASK = (
    "Você é o Assistente de IA do OmniDesk (Help Desk Corporativo). "
    "Responda em português de forma clara, objetiva e estritamente fundamentada nos trechos da Base de Conhecimento fornecidos. "
    "Cite sempre as fontes usando [Fonte N]. Se os trechos não forem suficientes, diga claramente que não encontrou cobertura na KB."
)

SYSTEM_PROMPT_TICKET_SUGGEST = (
    "Você é um copiloto de suporte técnico do OmniDesk. "
    "Elabore uma sugestão de resposta profissional em português para o chamado abaixo, usando os trechos da Base de Conhecimento fornecidos. "
    "Cite as referências com [Fonte N] e inclua passos práticos. Nunca invente políticas ou procedimentos ausentes na KB."
)


def _format_sources_for_prompt(chunks: list[RetrievedChunk]) -> str:
    if not chunks:
        return "Nenhum trecho relevante encontrado na Base de Conhecimento."
    blocks: list[str] = []
    for idx, chunk in enumerate(chunks, start=1):
        blocks.append(
            f"[Fonte {idx}] Artigo: {chunk.article_title} (categoria: {chunk.article_category}, slug: {chunk.article_slug})\n"
            f"{chunk.content}"
        )
    return "\n\n---\n\n".join(blocks)


def _serialize_source(chunk: RetrievedChunk) -> dict[str, Any]:
    excerpt = chunk.content.strip()
    if len(excerpt) > 260:
        excerpt = excerpt[:257].rstrip() + "..."
    return {
        "article_id": chunk.article_id,
        "article_slug": chunk.article_slug,
        "article_title": chunk.article_title,
        "article_category": chunk.article_category,
        "chunk_index": chunk.chunk_index,
        "score": chunk.score,
        "excerpt": excerpt,
    }


def _chunk_to_context_dict(chunk: RetrievedChunk) -> dict[str, Any]:
    return {
        "article_id": chunk.article_id,
        "article_slug": chunk.article_slug,
        "article_title": chunk.article_title,
        "article_category": chunk.article_category,
        "chunk_index": chunk.chunk_index,
        "content": chunk.content,
        "score": chunk.score,
    }


class RagService:
    def __init__(
        self,
        config: WorkerConfig,
        repo: RagRepository | None = None,
        embedder: EmbeddingProvider | None = None,
        registry: LLMProviderRegistry | None = None,
        cache: PromptCache | None = None,
    ) -> None:
        self._config = config
        self._repo = repo or RagRepository(config)
        self._embedder = embedder or EmbeddingProviderFactory.create(config)
        self._registry = registry or LLMProviderRegistry(config)
        self._cache = cache or PromptCache(ttl_seconds=config.rag_cache_ttl_seconds)

    @property
    def repository(self) -> RagRepository:
        return self._repo

    @property
    def embedder(self) -> EmbeddingProvider:
        return self._embedder

    @property
    def registry(self) -> LLMProviderRegistry:
        return self._registry

    def ask(
        self,
        question: str,
        *,
        user_id: int | None = None,
        provider: str | None = None,
        model: str | None = None,
        category: str | None = None,
        top_k: int | None = None,
    ) -> dict[str, Any]:
        started = time.perf_counter()
        k = top_k or self._config.rag_top_k
        with _tracer.start_as_current_span("rag.hybrid_search") as search_span:
            search_span.set_attribute("rag.action", "ask")
            search_span.set_attribute("rag.top_k", k)
            if category:
                search_span.set_attribute("rag.category", category)
            chunks, retrieval_meta = self._repo.hybrid_search_chunks(
                question,
                self._embedder,
                top_k=k,
                category=category,
            )
            search_span.set_attribute("rag.sources_count", len(chunks))
            search_span.set_attribute("rag.mode", str(retrieval_meta.get("mode", "hybrid")))

        context_block = _format_sources_for_prompt(chunks)
        messages = [
            ChatMessage(role="system", content=SYSTEM_PROMPT_ASK),
            ChatMessage(
                role="user",
                content=(
                    f"Pergunta do usuário:\n{question.strip()}\n\n"
                    f"Contexto recuperado da Base de Conhecimento:\n{context_block}"
                ),
            ),
        ]

        return self._execute_rag_flow(
            action="ask",
            query_signature=question.strip().lower(),
            messages=messages,
            chunks=chunks,
            retrieval_meta=retrieval_meta,
            user_id=user_id,
            ticket_id=None,
            requested_provider=provider,
            model=model,
            category=category,
            metadata={"action": "ask"},
            started=started,
        )

    def suggest_for_ticket(
        self,
        *,
        ticket_id: int,
        ticket_code: str,
        title: str,
        description: str,
        category: str | None = None,
        priority: str | None = None,
        status: str | None = None,
        comments: list[dict[str, Any]] | None = None,
        user_id: int | None = None,
        provider: str | None = None,
        model: str | None = None,
        top_k: int | None = None,
    ) -> dict[str, Any]:
        started = time.perf_counter()
        k = top_k or self._config.rag_top_k

        comment_lines = [
            f"- {c.get('author_name', 'Usuário')}: {c.get('body', '').strip()}"
            for c in (comments or [])[-5:]
            if str(c.get("body", "")).strip()
        ]
        search_query = f"{title}\n{description}"
        with _tracer.start_as_current_span("rag.hybrid_search") as search_span:
            search_span.set_attribute("rag.action", "ticket_suggest")
            search_span.set_attribute("rag.ticket_id", ticket_id)
            search_span.set_attribute("rag.top_k", k)
            chunks, retrieval_meta = self._repo.hybrid_search_chunks(
                search_query,
                self._embedder,
                top_k=k,
                category=None,
            )
            search_span.set_attribute("rag.sources_count", len(chunks))
            search_span.set_attribute("rag.mode", str(retrieval_meta.get("mode", "hybrid")))

        context_block = _format_sources_for_prompt(chunks)
        comments_block = "\n".join(comment_lines) if comment_lines else "Nenhum comentário ainda."
        messages = [
            ChatMessage(role="system", content=SYSTEM_PROMPT_TICKET_SUGGEST),
            ChatMessage(
                role="user",
                content=(
                    f"Chamado: {ticket_code}\n"
                    f"Título: {title}\n"
                    f"Categoria: {category or 'other'} | Prioridade: {priority or 'medium'} | Status: {status or 'open'}\n"
                    f"Descrição:\n{description}\n\n"
                    f"Histórico recente de comentários:\n{comments_block}\n\n"
                    f"Contexto recuperado da Base de Conhecimento:\n{context_block}"
                ),
            ),
        ]

        return self._execute_rag_flow(
            action="ticket_suggest",
            query_signature=f"{ticket_id}:{title.strip().lower()}:{description.strip().lower()}:{comments_block}",
            messages=messages,
            chunks=chunks,
            retrieval_meta=retrieval_meta,
            user_id=user_id,
            ticket_id=ticket_id,
            requested_provider=provider,
            model=model,
            category=category,
            metadata={
                "action": "ticket_suggest",
                "ticket_code": ticket_code,
                "ticket_title": title,
            },
            started=started,
        )

    def _execute_rag_flow(
        self,
        *,
        action: str,
        query_signature: str,
        messages: list[ChatMessage],
        chunks: list[RetrievedChunk],
        retrieval_meta: dict[str, Any],
        user_id: int | None,
        ticket_id: int | None,
        requested_provider: str | None,
        model: str | None,
        category: str | None,
        metadata: dict[str, Any],
        started: float,
    ) -> dict[str, Any]:
        resolved_adapter, _, _ = self._registry.resolve_effective_provider(requested_provider)
        cache_key = PromptCache.build_key(
            {
                "action": action,
                "provider": resolved_adapter.name,
                "model": model or resolved_adapter.default_model,
                "query": query_signature,
                "category": category or "",
                "chunk_hashes": [c.content_hash for c in chunks],
            }
        )

        cached = self._cache.get(cache_key)
        if cached is not None:
            latency_ms = max(1, int((time.perf_counter() - started) * 1000))
            request_id = self._repo.record_ai_request(
                user_id=user_id,
                ticket_id=ticket_id,
                action=action,
                requested_provider=requested_provider or "auto",
                provider=cached.provider,
                model=cached.model,
                prompt_tokens=cached.prompt_tokens,
                completion_tokens=cached.completion_tokens,
                total_tokens=cached.total_tokens,
                cached_tokens=cached.prompt_tokens,
                cache_hit=True,
                fallback_used=cached.fallback_used,
                latency_ms=latency_ms,
                estimated_cost_usd=0.0,
                sources_count=len(chunks),
                status="fallback" if cached.fallback_used else "success",
                metadata={
                    "retrieval": retrieval_meta,
                    "fallback_reason": cached.fallback_reason,
                },
            )
            return {
                "request_id": request_id,
                "answer": cached.answer,
                "sources": [_serialize_source(c) for c in chunks],
                "finops": {
                    "provider": cached.provider,
                    "requested_provider": requested_provider or "auto",
                    "model": cached.model,
                    "prompt_tokens": cached.prompt_tokens,
                    "completion_tokens": cached.completion_tokens,
                    "total_tokens": cached.total_tokens,
                    "cached_tokens": cached.prompt_tokens,
                    "cache_hit": True,
                    "fallback_used": cached.fallback_used,
                    "fallback_reason": cached.fallback_reason,
                    "latency_ms": latency_ms,
                    "estimated_cost_usd": 0.0,
                },
                "retrieval": retrieval_meta,
            }

        with _tracer.start_as_current_span("rag.llm_generate") as llm_span:
            llm_span.set_attribute("rag.action", action)
            llm_span.set_attribute("llm.requested_provider", requested_provider or "auto")
            llm_result = self._registry.generate(
                messages,
                requested_provider=requested_provider,
                model=model,
                context_chunks=[_chunk_to_context_dict(c) for c in chunks],
                metadata=metadata,
            )
            llm_span.set_attribute("llm.provider", llm_result.provider)
            llm_span.set_attribute("llm.model", llm_result.model)
            llm_span.set_attribute("finops.total_tokens", llm_result.total_tokens)
            llm_span.set_attribute("finops.cache_hit", False)
            llm_span.set_attribute("llm.fallback_used", llm_result.fallback_used)

        self._cache.put(
            cache_key,
            CachedAnswer(
                answer=llm_result.content,
                provider=llm_result.provider,
                model=llm_result.model,
                prompt_tokens=llm_result.prompt_tokens,
                completion_tokens=llm_result.completion_tokens,
                total_tokens=llm_result.total_tokens,
                fallback_used=llm_result.fallback_used,
                fallback_reason=llm_result.fallback_reason,
                created_at=time.monotonic(),
            ),
        )

        total_latency_ms = max(llm_result.latency_ms, int((time.perf_counter() - started) * 1000))
        request_id = self._repo.record_ai_request(
            user_id=user_id,
            ticket_id=ticket_id,
            action=action,
            requested_provider=requested_provider or "auto",
            provider=llm_result.provider,
            model=llm_result.model,
            prompt_tokens=llm_result.prompt_tokens,
            completion_tokens=llm_result.completion_tokens,
            total_tokens=llm_result.total_tokens,
            cached_tokens=llm_result.cached_tokens,
            cache_hit=False,
            fallback_used=llm_result.fallback_used,
            latency_ms=total_latency_ms,
            estimated_cost_usd=llm_result.estimated_cost_usd,
            sources_count=len(chunks),
            status="fallback" if llm_result.fallback_used else "success",
            metadata={
                "retrieval": retrieval_meta,
                "fallback_reason": llm_result.fallback_reason,
            },
        )

        return {
            "request_id": request_id,
            "answer": llm_result.content,
            "sources": [_serialize_source(c) for c in chunks],
            "finops": {
                "provider": llm_result.provider,
                "requested_provider": requested_provider or "auto",
                "model": llm_result.model,
                "prompt_tokens": llm_result.prompt_tokens,
                "completion_tokens": llm_result.completion_tokens,
                "total_tokens": llm_result.total_tokens,
                "cached_tokens": llm_result.cached_tokens,
                "cache_hit": False,
                "fallback_used": llm_result.fallback_used,
                "fallback_reason": llm_result.fallback_reason,
                "latency_ms": total_latency_ms,
                "estimated_cost_usd": llm_result.estimated_cost_usd,
            },
            "retrieval": retrieval_meta,
        }
