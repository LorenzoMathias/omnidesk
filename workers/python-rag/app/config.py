from dataclasses import dataclass
import os


def _parse_bool(value: str | None, default: bool) -> bool:
    if value is None or value.strip() == "":
        return default
    return value.strip().lower() in {"1", "true", "yes", "on"}


@dataclass(frozen=True)
class WorkerConfig:
    kafka_brokers: str
    kafka_group_id: str
    kafka_topic: str
    db_host: str
    db_port: int
    db_name: str
    db_user: str
    db_password: str
    chunk_size: int
    chunk_overlap: int
    # Phase 3: AI Service, LLM Abstraction, Embeddings & FinOps
    ai_internal_token: str = "omnidesk-internal-ai-dev-token"
    llm_provider: str = "auto"
    llm_fallback_to_mock: bool = True
    llm_timeout_seconds: float = 30.0
    openai_api_key: str = ""
    openai_model: str = "gpt-4o-mini"
    openai_base_url: str = "https://api.openai.com/v1"
    anthropic_api_key: str = ""
    anthropic_model: str = "claude-3-5-haiku-latest"
    anthropic_base_url: str = "https://api.anthropic.com"
    gemini_api_key: str = ""
    gemini_model: str = "gemini-2.0-flash"
    gemini_base_url: str = "https://generativelanguage.googleapis.com/v1beta"
    embedding_provider: str = "local"
    embedding_dimensions: int = 384
    openai_embedding_model: str = "text-embedding-3-small"
    gemini_embedding_model: str = "text-embedding-004"
    rag_top_k: int = 4
    rag_cache_ttl_seconds: int = 300
    # Phase 4: Distributed Tracing (OpenTelemetry)
    otel_enabled: bool = False
    otel_service_name: str = "omnidesk-ai-service"
    otel_exporter_endpoint: str = "http://otel-collector:4318"

    @classmethod
    def from_env(cls) -> "WorkerConfig":
        return cls(
            kafka_brokers=os.getenv("KAFKA_BROKERS", "kafka:9092"),
            kafka_group_id=os.getenv("KAFKA_GROUP_ID", "omnidesk-python-rag"),
            kafka_topic=os.getenv("KAFKA_TOPIC", "omnidesk.public.kb_articles"),
            db_host=os.getenv("DB_HOST", "pgbouncer"),
            db_port=int(os.getenv("DB_PORT", "6432")),
            db_name=os.getenv("DB_DATABASE", "omnidesk"),
            db_user=os.getenv("DB_USERNAME", "omnidesk"),
            db_password=os.getenv("DB_PASSWORD", "omnidesk_secret_dev"),
            chunk_size=int(os.getenv("RAG_CHUNK_SIZE", "500")),
            chunk_overlap=int(os.getenv("RAG_CHUNK_OVERLAP", "80")),
            ai_internal_token=os.getenv("AI_INTERNAL_TOKEN", "omnidesk-internal-ai-dev-token").strip(),
            llm_provider=os.getenv("LLM_PROVIDER", "auto").strip().lower(),
            llm_fallback_to_mock=_parse_bool(os.getenv("LLM_FALLBACK_TO_MOCK"), True),
            llm_timeout_seconds=float(os.getenv("LLM_TIMEOUT_SECONDS", "30")),
            openai_api_key=os.getenv("OPENAI_API_KEY", "").strip(),
            openai_model=os.getenv("OPENAI_MODEL", "gpt-4o-mini").strip(),
            openai_base_url=os.getenv("OPENAI_BASE_URL", "https://api.openai.com/v1").rstrip("/"),
            anthropic_api_key=os.getenv("ANTHROPIC_API_KEY", "").strip(),
            anthropic_model=os.getenv("ANTHROPIC_MODEL", "claude-3-5-haiku-latest").strip(),
            anthropic_base_url=os.getenv("ANTHROPIC_BASE_URL", "https://api.anthropic.com").rstrip("/"),
            gemini_api_key=os.getenv("GEMINI_API_KEY", "").strip(),
            gemini_model=os.getenv("GEMINI_MODEL", "gemini-2.0-flash").strip(),
            gemini_base_url=os.getenv(
                "GEMINI_BASE_URL", "https://generativelanguage.googleapis.com/v1beta"
            ).rstrip("/"),
            embedding_provider=os.getenv("EMBEDDING_PROVIDER", "local").strip().lower(),
            embedding_dimensions=int(os.getenv("EMBEDDING_DIMENSIONS", "384")),
            openai_embedding_model=os.getenv("OPENAI_EMBEDDING_MODEL", "text-embedding-3-small").strip(),
            gemini_embedding_model=os.getenv("GEMINI_EMBEDDING_MODEL", "text-embedding-004").strip(),
            rag_top_k=int(os.getenv("RAG_TOP_K", "4")),
            rag_cache_ttl_seconds=int(os.getenv("RAG_CACHE_TTL_SECONDS", "300")),
            otel_enabled=_parse_bool(os.getenv("OTEL_ENABLED"), False),
            otel_service_name=os.getenv("OTEL_SERVICE_NAME", "omnidesk-ai-service").strip(),
            otel_exporter_endpoint=os.getenv("OTEL_EXPORTER_OTLP_ENDPOINT", "http://otel-collector:4318").rstrip("/"),
        )
