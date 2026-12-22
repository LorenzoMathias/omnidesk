from typing import Any

from fastapi.testclient import TestClient
import pytest

from app.config import WorkerConfig
from app.db import RetrievedChunk
from app.embeddings import LocalDeterministicEmbeddingProvider, cosine_similarity
from app.finops import PromptCache, calculate_cost_usd
from app.llm import ChatMessage, LLMProviderError, LLMProviderRegistry, MockLocalAdapter
from app.rag import RagService
from app.api import create_app


def _make_config(**overrides: Any) -> WorkerConfig:
    defaults: dict[str, Any] = {
        "kafka_brokers": "kafka:9092",
        "kafka_group_id": "test-group",
        "kafka_topic": "omnidesk.public.kb_articles",
        "db_host": "localhost",
        "db_port": 6432,
        "db_name": "omnidesk",
        "db_user": "omnidesk",
        "db_password": "secret",
        "chunk_size": 500,
        "chunk_overlap": 80,
        "ai_internal_token": "super-secret-internal-token",
        "llm_provider": "auto",
        "llm_fallback_to_mock": True,
    }
    defaults.update(overrides)
    return WorkerConfig(**defaults)


class FakeRagRepository:
    def __init__(self, chunks: list[RetrievedChunk]) -> None:
        self._chunks = chunks
        self.recorded_requests: list[dict[str, Any]] = []

    def check_health(self) -> dict[str, Any]:
        return {
            "connected": True,
            "pgvector_enabled": False,
            "published_chunks": len(self._chunks),
            "embedded_chunks": len(self._chunks),
        }

    def hybrid_search_chunks(
        self,
        query: str,
        embedder: Any,
        *,
        top_k: int = 4,
        category: str | None = None,
    ) -> tuple[list[RetrievedChunk], dict[str, Any]]:
        filtered = [c for c in self._chunks if not category or c.article_category == category][:top_k]
        return filtered, {
            "mode": "hybrid_jsonb_fts",
            "candidates_evaluated": len(self._chunks),
            "sources_returned": len(filtered),
            "embedding_provider": embedder.name,
            "embedding_model": embedder.model,
        }

    def reindex_published_articles(self, embedder: Any) -> dict[str, int]:
        return {"articles_indexed": 2, "chunks_indexed": len(self._chunks)}

    def record_ai_request(self, **kwargs: Any) -> int:
        self.recorded_requests.append(kwargs)
        return len(self.recorded_requests)


def test_local_deterministic_embeddings_semantic_similarity() -> None:
    embedder = LocalDeterministicEmbeddingProvider(dimensions=384)
    q = embedder.embed("Erro de autenticacao VPN corporativa apos troca de senha")
    doc_vpn = embedder.embed(
        "Solucao de problemas na VPN corporativa apos atualizacao de senha. Limpe o cache de credenciais do cliente VPN."
    )
    doc_billing = embedder.embed("Emissao de nota fiscal mensal e boleto bancario no setor financeiro.")

    assert q.dimensions == 384
    assert q.vector == embedder.embed("Erro de autenticação VPN corporativa após troca de senha").vector
    assert cosine_similarity(q.vector, doc_vpn.vector) > cosine_similarity(q.vector, doc_billing.vector)


def test_finops_cost_calculation_with_prompt_caching() -> None:
    regular = calculate_cost_usd("openai", "gpt-4o-mini", prompt_tokens=1000, completion_tokens=500, cached_tokens=0)
    cached = calculate_cost_usd("openai", "gpt-4o-mini", prompt_tokens=1000, completion_tokens=500, cached_tokens=800)
    mock_cost = calculate_cost_usd("mock", "omnidesk-rag-mock-v1", prompt_tokens=1000, completion_tokens=500)

    assert regular > cached > 0.0
    assert mock_cost == 0.0


def test_llm_registry_auto_and_fallback_behavior() -> None:
    cfg = _make_config(llm_provider="auto", llm_fallback_to_mock=True)
    registry = LLMProviderRegistry(cfg)

    assert registry.resolve_default_provider_name() == "mock"

    # Requesting openai without key falls back cleanly to mock
    result = registry.generate(
        [ChatMessage(role="user", content="Como resetar VPN?")],
        requested_provider="openai",
        context_chunks=[{"article_title": "VPN", "content": "1. Encerre sessões antigas.\n2. Limpe o cache."}],
        metadata={"action": "ask"},
    )
    assert result.provider == "mock"
    assert result.fallback_used is True
    assert result.fallback_reason is not None
    assert "[Fonte 1]" in result.content

    # Strict mode raises when key is absent
    strict_cfg = _make_config(llm_fallback_to_mock=False)
    strict_registry = LLMProviderRegistry(strict_cfg)
    with pytest.raises(LLMProviderError):
        strict_registry.generate([ChatMessage(role="user", content="Teste")], requested_provider="anthropic")


def test_rag_service_prompt_cache_and_finops_logging() -> None:
    cfg = _make_config()
    sample_chunk = RetrievedChunk(
        chunk_id=1,
        article_id=2,
        article_slug="solucao-problemas-vpn-apos-troca-senha",
        article_title="Solução de problemas na VPN corporativa",
        article_category="access",
        chunk_index=0,
        content="1. Encerre todas as sessões antigas.\n2. Limpe o cache de credenciais do cliente VPN.",
        content_hash="abc123",
        score=0.87,
        vector_score=0.82,
        fts_score=0.95,
        keyword_score=0.85,
    )
    fake_repo = FakeRagRepository([sample_chunk])
    service = RagService(cfg, repo=fake_repo, cache=PromptCache(ttl_seconds=60))

    first = service.ask("Como resolver erro na VPN após trocar senha?", user_id=10, provider="mock")
    assert first["finops"]["cache_hit"] is False
    assert first["finops"]["provider"] == "mock"
    assert len(first["sources"]) == 1
    assert "[Fonte 1]" in first["answer"]

    second = service.ask("Como resolver erro na VPN após trocar senha?", user_id=10, provider="mock")
    assert second["finops"]["cache_hit"] is True
    assert second["finops"]["estimated_cost_usd"] == 0.0
    assert second["finops"]["cached_tokens"] == first["finops"]["prompt_tokens"]
    assert len(fake_repo.recorded_requests) == 2


def test_fastapi_enforces_internal_token_on_v1_endpoints() -> None:
    cfg = _make_config(ai_internal_token="token-valido-123")
    sample_chunk = RetrievedChunk(
        chunk_id=1,
        article_id=1,
        article_slug="como-configurar-sso-oauth21-pkce",
        article_title="Como funciona o SSO OAuth 2.1 + PKCE",
        article_category="security",
        chunk_index=0,
        content="Os Access Tokens JWT possuem vida curta (15 minutos) com rotação de refresh token.",
        content_hash="hash-sso-1",
        score=0.91,
        vector_score=0.9,
        fts_score=0.95,
        keyword_score=0.88,
    )
    fake_repo = FakeRagRepository([sample_chunk])
    service = RagService(cfg, repo=fake_repo)
    app = create_app(config=cfg, rag_service=service)
    client = TestClient(app)

    # /health is public
    assert client.get("/health").status_code == 200

    # Missing or wrong token on /v1/* -> 401
    assert client.get("/v1/providers").status_code == 401
    assert client.get("/v1/providers", headers={"X-Internal-Token": "wrong"}).status_code == 401
    assert client.post("/v1/rag/ask", json={"question": "Como funciona o SSO?"}).status_code == 401
    assert client.post(
        "/v1/rag/ticket-suggest",
        json={"ticket_id": 1, "ticket_code": "OMN-000001", "title": "Erro SSO", "description": "Falha no token"},
    ).status_code == 401
    assert client.post("/v1/rag/reindex").status_code == 401

    # Valid internal token succeeds
    headers = {"X-Internal-Token": "token-valido-123"}
    providers_res = client.get("/v1/providers", headers=headers)
    assert providers_res.status_code == 200
    assert providers_res.json()["default_provider"] == "mock"

    ask_res = client.post(
        "/v1/rag/ask",
        headers=headers,
        json={"question": "Como funciona o SSO OAuth 2.1?", "user_id": 1, "provider": "auto"},
    )
    assert ask_res.status_code == 200
    body = ask_res.json()
    assert body["finops"]["provider"] == "mock"
    assert len(body["sources"]) == 1

    suggest_res = client.post(
        "/v1/rag/ticket-suggest",
        headers=headers,
        json={
            "ticket_id": 1,
            "ticket_code": "OMN-000001",
            "title": "Dúvida sobre renovação de token SSO",
            "description": "Como funciona a rotação do refresh token?",
            "user_id": 1,
        },
    )
    assert suggest_res.status_code == 200
    assert "OMN-000001" in suggest_res.json()["answer"]


def test_fastapi_propagates_w3c_traceparent_header() -> None:
    cfg = _make_config(ai_internal_token="token-trace-123", otel_enabled=False)
    fake_repo = FakeRagRepository([])
    service = RagService(cfg, repo=fake_repo)
    app = create_app(config=cfg, rag_service=service)
    client = TestClient(app)

    incoming_trace_id = "4bf92f3577b34da6a3ce929d0e0e4736"
    incoming_parent_span = "00f067aa0ba902b7"
    incoming_traceparent = f"00-{incoming_trace_id}-{incoming_parent_span}-01"

    response = client.get(
        "/v1/providers",
        headers={
            "X-Internal-Token": "token-trace-123",
            "traceparent": incoming_traceparent,
        },
    )

    assert response.status_code == 200
    assert response.headers.get("x-trace-id") == incoming_trace_id
    out_traceparent = response.headers.get("traceparent", "")
    assert out_traceparent.startswith(f"00-{incoming_trace_id}-")
    assert out_traceparent != incoming_traceparent
