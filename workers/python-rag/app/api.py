from contextlib import asynccontextmanager
import hmac
from typing import Any, Literal

from fastapi import Depends, FastAPI, Header, HTTPException, status
from pydantic import BaseModel, Field

from app.config import WorkerConfig
from app.llm import LLMProviderError
from app.rag import RagService
from app.telemetry import configure_telemetry


class AskRequest(BaseModel):
    question: str = Field(..., min_length=3, max_length=2000)
    user_id: int | None = None
    provider: Literal["auto", "mock", "openai", "anthropic", "gemini"] | None = "auto"
    model: str | None = Field(default=None, max_length=100)
    category: str | None = Field(default=None, max_length=50)
    top_k: int = Field(default=4, ge=1, le=8)


class TicketCommentContext(BaseModel):
    author_name: str = Field(default="Usuário", max_length=120)
    body: str = Field(..., min_length=1, max_length=4000)


class TicketSuggestRequest(BaseModel):
    ticket_id: int = Field(..., ge=1)
    ticket_code: str = Field(..., min_length=2, max_length=40)
    title: str = Field(..., min_length=3, max_length=255)
    description: str = Field(..., min_length=3, max_length=10000)
    category: str | None = Field(default=None, max_length=50)
    priority: str | None = Field(default=None, max_length=30)
    status: str | None = Field(default=None, max_length=40)
    comments: list[TicketCommentContext] = Field(default_factory=list)
    user_id: int | None = None
    provider: Literal["auto", "mock", "openai", "anthropic", "gemini"] | None = "auto"
    model: str | None = Field(default=None, max_length=100)
    top_k: int = Field(default=4, ge=1, le=8)


def create_app(
    config: WorkerConfig | None = None,
    rag_service: RagService | None = None,
) -> FastAPI:
    cfg = config or WorkerConfig.from_env()
    service = rag_service or RagService(cfg)

    def verify_internal_token(
        x_internal_token: str | None = Header(default=None, alias="X-Internal-Token"),
    ) -> None:
        expected = cfg.ai_internal_token
        if not expected:
            raise HTTPException(
                status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
                detail="AI_INTERNAL_TOKEN não configurado no serviço de IA.",
            )
        if not x_internal_token or not hmac.compare_digest(x_internal_token, expected):
            raise HTTPException(
                status_code=status.HTTP_401_UNAUTHORIZED,
                detail="Token interno inválido ou ausente.",
            )

    @asynccontextmanager
    async def lifespan(_app: FastAPI):
        if rag_service is None:
            try:
                service.repository.wait_until_ready(retries=10, delay_seconds=1.5)
                service.repository.backfill_missing_embeddings(service.embedder)
            except Exception:
                # Mantém o serviço inicializável; /health indicará o estado real do banco.
                pass
        yield

    app = FastAPI(
        title="OmniDesk AI & RAG Service",
        version="1.0.0",
        description="Serviço interno de IA com abstração de LLMs (Adapter Pattern), RAG híbrido sobre kb_document_chunks e telemetria FinOps.",
        lifespan=lifespan,
    )
    configure_telemetry(app, cfg)

    @app.get("/health")
    def health() -> dict[str, Any]:
        try:
            db_health = service.repository.check_health()
            overall = "ok"
        except Exception as exc:
            db_health = {"connected": False, "error": str(exc)}
            overall = "degraded"

        return {
            "status": overall,
            "service": "omnidesk-ai-rag",
            "database": db_health,
            "default_provider": service.registry.resolve_default_provider_name(),
            "embedding_provider": service.embedder.name,
            "embedding_model": service.embedder.model,
        }

    @app.get("/v1/providers", dependencies=[Depends(verify_internal_token)])
    def list_providers() -> dict[str, Any]:
        return {
            "default_provider": service.registry.resolve_default_provider_name(),
            "fallback_to_mock": cfg.llm_fallback_to_mock,
            "embedding": {
                "provider": service.embedder.name,
                "model": service.embedder.model,
                "dimensions": service.embedder.dimensions,
            },
            "providers": service.registry.list_providers(),
        }

    @app.post("/v1/rag/ask", dependencies=[Depends(verify_internal_token)])
    def rag_ask(payload: AskRequest) -> dict[str, Any]:
        try:
            return service.ask(
                payload.question,
                user_id=payload.user_id,
                provider=payload.provider,
                model=payload.model,
                category=payload.category,
                top_k=payload.top_k,
            )
        except LLMProviderError as exc:
            raise HTTPException(status_code=status.HTTP_400_BAD_REQUEST, detail=str(exc)) from exc

    @app.post("/v1/rag/ticket-suggest", dependencies=[Depends(verify_internal_token)])
    def rag_ticket_suggest(payload: TicketSuggestRequest) -> dict[str, Any]:
        try:
            return service.suggest_for_ticket(
                ticket_id=payload.ticket_id,
                ticket_code=payload.ticket_code,
                title=payload.title,
                description=payload.description,
                category=payload.category,
                priority=payload.priority,
                status=payload.status,
                comments=[c.model_dump() for c in payload.comments],
                user_id=payload.user_id,
                provider=payload.provider,
                model=payload.model,
                top_k=payload.top_k,
            )
        except LLMProviderError as exc:
            raise HTTPException(status_code=status.HTTP_400_BAD_REQUEST, detail=str(exc)) from exc

    @app.post("/v1/rag/reindex", dependencies=[Depends(verify_internal_token)])
    def rag_reindex() -> dict[str, Any]:
        stats = service.repository.reindex_published_articles(service.embedder)
        return {
            "status": "ok",
            "embedding_provider": service.embedder.name,
            "embedding_model": service.embedder.model,
            **stats,
        }

    return app


app = create_app()
