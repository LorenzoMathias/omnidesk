from abc import ABC, abstractmethod
from dataclasses import dataclass
import re
import time
from typing import Any

import httpx

from app.chunker import estimate_tokens
from app.config import WorkerConfig
from app.finops import calculate_cost_usd


class LLMProviderError(RuntimeError):
    """Raised when an LLM provider cannot fulfill a completion request."""


@dataclass(frozen=True)
class ChatMessage:
    role: str  # "system" | "user" | "assistant"
    content: str


@dataclass(frozen=True)
class LLMResult:
    content: str
    provider: str
    model: str
    prompt_tokens: int
    completion_tokens: int
    total_tokens: int
    cached_tokens: int
    latency_ms: int
    estimated_cost_usd: float
    fallback_used: bool = False
    fallback_reason: str | None = None


class LLMProvider(ABC):
    name: str
    default_model: str

    @abstractmethod
    def is_configured(self) -> bool:
        raise NotImplementedError

    @abstractmethod
    def generate(
        self,
        messages: list[ChatMessage],
        *,
        model: str | None = None,
        temperature: float = 0.2,
        max_tokens: int = 700,
        context_chunks: list[dict[str, Any]] | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> LLMResult:
        raise NotImplementedError


class OpenAIAdapter(LLMProvider):
    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self.name = "openai"
        self.default_model = config.openai_model

    def is_configured(self) -> bool:
        return bool(self._config.openai_api_key)

    def generate(
        self,
        messages: list[ChatMessage],
        *,
        model: str | None = None,
        temperature: float = 0.2,
        max_tokens: int = 700,
        context_chunks: list[dict[str, Any]] | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> LLMResult:
        if not self.is_configured():
            raise LLMProviderError("OPENAI_API_KEY não configurada.")

        target_model = model or self.default_model
        started = time.perf_counter()
        with httpx.Client(timeout=self._config.llm_timeout_seconds) as client:
            response = client.post(
                f"{self._config.openai_base_url}/chat/completions",
                headers={
                    "Authorization": f"Bearer {self._config.openai_api_key}",
                    "Content-Type": "application/json",
                },
                json={
                    "model": target_model,
                    "messages": [{"role": m.role, "content": m.content} for m in messages],
                    "temperature": temperature,
                    "max_tokens": max_tokens,
                },
            )
            response.raise_for_status()
            data = response.json()

        latency_ms = max(1, int((time.perf_counter() - started) * 1000))
        content = str(data["choices"][0]["message"]["content"]).strip()
        usage = data.get("usage") or {}
        prompt_tokens = int(usage.get("prompt_tokens") or estimate_tokens("\n".join(m.content for m in messages)))
        completion_tokens = int(usage.get("completion_tokens") or estimate_tokens(content))
        total_tokens = int(usage.get("total_tokens") or (prompt_tokens + completion_tokens))
        cached_tokens = int((usage.get("prompt_tokens_details") or {}).get("cached_tokens") or 0)
        cost = calculate_cost_usd(self.name, target_model, prompt_tokens, completion_tokens, cached_tokens)

        return LLMResult(
            content=content,
            provider=self.name,
            model=target_model,
            prompt_tokens=prompt_tokens,
            completion_tokens=completion_tokens,
            total_tokens=total_tokens,
            cached_tokens=cached_tokens,
            latency_ms=latency_ms,
            estimated_cost_usd=cost,
        )


class AnthropicAdapter(LLMProvider):
    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self.name = "anthropic"
        self.default_model = config.anthropic_model

    def is_configured(self) -> bool:
        return bool(self._config.anthropic_api_key)

    def generate(
        self,
        messages: list[ChatMessage],
        *,
        model: str | None = None,
        temperature: float = 0.2,
        max_tokens: int = 700,
        context_chunks: list[dict[str, Any]] | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> LLMResult:
        if not self.is_configured():
            raise LLMProviderError("ANTHROPIC_API_KEY não configurada.")

        target_model = model or self.default_model
        system_parts = [m.content for m in messages if m.role == "system"]
        conversation = [
            {"role": m.role, "content": m.content}
            for m in messages
            if m.role != "system"
        ]

        payload: dict[str, Any] = {
            "model": target_model,
            "max_tokens": max_tokens,
            "temperature": temperature,
            "messages": conversation,
        }
        if system_parts:
            payload["system"] = [
                {
                    "type": "text",
                    "text": "\n\n".join(system_parts),
                    "cache_control": {"type": "ephemeral"},
                }
            ]

        started = time.perf_counter()
        with httpx.Client(timeout=self._config.llm_timeout_seconds) as client:
            response = client.post(
                f"{self._config.anthropic_base_url}/v1/messages",
                headers={
                    "x-api-key": self._config.anthropic_api_key,
                    "anthropic-version": "2023-06-01",
                    "Content-Type": "application/json",
                },
                json=payload,
            )
            response.raise_for_status()
            data = response.json()

        latency_ms = max(1, int((time.perf_counter() - started) * 1000))
        blocks = data.get("content") or []
        content = "\n".join(str(b.get("text", "")) for b in blocks if b.get("type") == "text").strip()
        usage = data.get("usage") or {}
        prompt_tokens = int(usage.get("input_tokens") or estimate_tokens("\n".join(m.content for m in messages)))
        completion_tokens = int(usage.get("output_tokens") or estimate_tokens(content))
        cached_tokens = int(usage.get("cache_read_input_tokens") or 0)
        total_tokens = prompt_tokens + completion_tokens
        cost = calculate_cost_usd(self.name, target_model, prompt_tokens, completion_tokens, cached_tokens)

        return LLMResult(
            content=content,
            provider=self.name,
            model=target_model,
            prompt_tokens=prompt_tokens,
            completion_tokens=completion_tokens,
            total_tokens=total_tokens,
            cached_tokens=cached_tokens,
            latency_ms=latency_ms,
            estimated_cost_usd=cost,
        )


class GeminiAdapter(LLMProvider):
    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self.name = "gemini"
        self.default_model = config.gemini_model

    def is_configured(self) -> bool:
        return bool(self._config.gemini_api_key)

    def generate(
        self,
        messages: list[ChatMessage],
        *,
        model: str | None = None,
        temperature: float = 0.2,
        max_tokens: int = 700,
        context_chunks: list[dict[str, Any]] | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> LLMResult:
        if not self.is_configured():
            raise LLMProviderError("GEMINI_API_KEY não configurada.")

        target_model = model or self.default_model
        system_parts = [m.content for m in messages if m.role == "system"]
        contents = [
            {
                "role": "model" if m.role == "assistant" else "user",
                "parts": [{"text": m.content}],
            }
            for m in messages
            if m.role != "system"
        ]

        payload: dict[str, Any] = {
            "contents": contents,
            "generationConfig": {
                "temperature": temperature,
                "maxOutputTokens": max_tokens,
            },
        }
        if system_parts:
            payload["systemInstruction"] = {
                "parts": [{"text": "\n\n".join(system_parts)}],
            }

        url = f"{self._config.gemini_base_url}/models/{target_model}:generateContent?key={self._config.gemini_api_key}"
        started = time.perf_counter()
        with httpx.Client(timeout=self._config.llm_timeout_seconds) as client:
            response = client.post(url, json=payload)
            response.raise_for_status()
            data = response.json()

        latency_ms = max(1, int((time.perf_counter() - started) * 1000))
        candidates = data.get("candidates") or []
        parts = ((candidates[0].get("content") or {}).get("parts") or []) if candidates else []
        content = "\n".join(str(p.get("text", "")) for p in parts if p.get("text")).strip()
        usage = data.get("usageMetadata") or {}
        prompt_tokens = int(usage.get("promptTokenCount") or estimate_tokens("\n".join(m.content for m in messages)))
        completion_tokens = int(usage.get("candidatesTokenCount") or estimate_tokens(content))
        cached_tokens = int(usage.get("cachedContentTokenCount") or 0)
        total_tokens = int(usage.get("totalTokenCount") or (prompt_tokens + completion_tokens))
        cost = calculate_cost_usd(self.name, target_model, prompt_tokens, completion_tokens, cached_tokens)

        return LLMResult(
            content=content,
            provider=self.name,
            model=target_model,
            prompt_tokens=prompt_tokens,
            completion_tokens=completion_tokens,
            total_tokens=total_tokens,
            cached_tokens=cached_tokens,
            latency_ms=latency_ms,
            estimated_cost_usd=cost,
        )


def _extract_clean_lines(chunk_content: str, max_lines: int = 5) -> list[str]:
    lines: list[str] = []
    for raw_line in chunk_content.splitlines():
        cleaned = raw_line.strip()
        if not cleaned or cleaned.startswith("#"):
            continue
        cleaned = re.sub(r"\*\*(.*?)\*\*", r"\1", cleaned)
        lines.append(cleaned)
        if len(lines) >= max_lines:
            break
    return lines


class MockLocalAdapter(LLMProvider):
    """Deterministic grounded local adapter for zero-cost offline execution and testing."""

    def __init__(self) -> None:
        self.name = "mock"
        self.default_model = "omnidesk-rag-mock-v1"

    def is_configured(self) -> bool:
        return True

    def generate(
        self,
        messages: list[ChatMessage],
        *,
        model: str | None = None,
        temperature: float = 0.2,
        max_tokens: int = 700,
        context_chunks: list[dict[str, Any]] | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> LLMResult:
        started = time.perf_counter()
        meta = metadata or {}
        action = str(meta.get("action") or "ask")
        chunks = context_chunks or []

        if not chunks:
            if action == "ticket_suggest":
                ticket_code = meta.get("ticket_code") or "este chamado"
                answer = (
                    f"Olá! Analisei os detalhes do chamado {ticket_code}, mas não encontrei um artigo publicado "
                    "na Base de Conhecimento que cubra diretamente este cenário.\n\n"
                    "Próximos passos recomendados:\n"
                    "- Solicitar evidências adicionais (mensagens de erro, horário da ocorrência e ambiente afetado).\n"
                    "- Escalonar para o time responsável pela categoria do chamado.\n"
                    "- Após a resolução, documentar o procedimento em um novo artigo da Base de Conhecimento."
                )
            else:
                answer = (
                    "Não encontrei artigos publicados na Base de Conhecimento com relevância suficiente "
                    "para responder com segurança a essa pergunta.\n\n"
                    "Sugestão: tente reformular com termos técnicos relacionados ou abra um chamado na aba **Chamados** "
                    "para apoio da equipe de suporte."
                )
        else:
            sections: list[str] = []
            if action == "ticket_suggest":
                ticket_code = meta.get("ticket_code") or "chamado"
                ticket_title = meta.get("ticket_title") or ""
                intro = (
                    f"Olá! Com base na Base de Conhecimento do OmniDesk, segue uma sugestão de atendimento "
                    f"para o chamado {ticket_code}"
                    + (f" ({ticket_title})" if ticket_title else "")
                    + ":"
                )
                sections.append(intro)
            else:
                sections.append("Com base nos artigos publicados na Base de Conhecimento do OmniDesk:")

            for idx, chunk in enumerate(chunks[:3], start=1):
                title = str(chunk.get("article_title") or "Artigo da KB")
                lines = _extract_clean_lines(str(chunk.get("content") or ""), max_lines=4)
                if not lines:
                    continue
                bullet_body = "\n".join(f"  {line}" if line.startswith(("-", "1.", "2.", "3.")) else f"  - {line}" for line in lines)
                sections.append(f"**{title}** [Fonte {idx}]:\n{bullet_body}")

            if action == "ticket_suggest":
                sections.append(
                    "Caso o procedimento acima não resolva o problema, por favor nos informe o erro exato "
                    "apresentado para darmos continuidade ao diagnóstico."
                )

            answer = "\n\n".join(sections)

        prompt_tokens = estimate_tokens("\n".join(m.content for m in messages))
        completion_tokens = estimate_tokens(answer)
        total_tokens = prompt_tokens + completion_tokens
        latency_ms = max(1, int((time.perf_counter() - started) * 1000))

        return LLMResult(
            content=answer,
            provider=self.name,
            model=self.default_model,
            prompt_tokens=prompt_tokens,
            completion_tokens=completion_tokens,
            total_tokens=total_tokens,
            cached_tokens=0,
            latency_ms=latency_ms,
            estimated_cost_usd=0.0,
        )


class LLMProviderRegistry:
    SUPPORTED_PROVIDERS = ("openai", "anthropic", "gemini", "mock")

    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self._adapters: dict[str, LLMProvider] = {
            "openai": OpenAIAdapter(config),
            "anthropic": AnthropicAdapter(config),
            "gemini": GeminiAdapter(config),
            "mock": MockLocalAdapter(),
        }

    def list_providers(self) -> list[dict[str, Any]]:
        return [
            {
                "name": name,
                "configured": adapter.is_configured(),
                "default_model": adapter.default_model,
                "is_default": name == self.resolve_default_provider_name(),
            }
            for name, adapter in self._adapters.items()
        ]

    def resolve_default_provider_name(self) -> str:
        configured_default = self._config.llm_provider
        if configured_default in self._adapters:
            if configured_default == "mock" or self._adapters[configured_default].is_configured():
                return configured_default
            if self._config.llm_fallback_to_mock:
                return "mock"
            return configured_default

        # "auto": seleciona primeiro provedor real com API key configurada; senão "mock"
        for candidate in ("openai", "anthropic", "gemini"):
            if self._adapters[candidate].is_configured():
                return candidate
        return "mock"

    def resolve_effective_provider(self, requested_provider: str | None) -> tuple[LLMProvider, bool, str | None]:
        requested = (requested_provider or "auto").strip().lower()
        if requested in ("", "auto"):
            resolved_name = self.resolve_default_provider_name()
            return self._adapters[resolved_name], False, None

        if requested not in self._adapters:
            raise LLMProviderError(
                f"Provedor LLM inválido: '{requested}'. Opções válidas: {', '.join(self.SUPPORTED_PROVIDERS)} ou auto."
            )

        adapter = self._adapters[requested]
        if adapter.is_configured():
            return adapter, False, None

        if self._config.llm_fallback_to_mock:
            return (
                self._adapters["mock"],
                True,
                f"Chave do provedor '{requested}' não configurada; fallback automático para 'mock'.",
            )

        raise LLMProviderError(f"Provedor '{requested}' não possui API key configurada.")

    def generate(
        self,
        messages: list[ChatMessage],
        *,
        requested_provider: str | None = None,
        model: str | None = None,
        temperature: float = 0.2,
        max_tokens: int = 700,
        context_chunks: list[dict[str, Any]] | None = None,
        metadata: dict[str, Any] | None = None,
    ) -> LLMResult:
        adapter, fallback_used, fallback_reason = self.resolve_effective_provider(requested_provider)

        try:
            result = adapter.generate(
                messages,
                model=model if adapter.name != "mock" else None,
                temperature=temperature,
                max_tokens=max_tokens,
                context_chunks=context_chunks,
                metadata=metadata,
            )
            if fallback_used:
                return LLMResult(
                    content=result.content,
                    provider=result.provider,
                    model=result.model,
                    prompt_tokens=result.prompt_tokens,
                    completion_tokens=result.completion_tokens,
                    total_tokens=result.total_tokens,
                    cached_tokens=result.cached_tokens,
                    latency_ms=result.latency_ms,
                    estimated_cost_usd=result.estimated_cost_usd,
                    fallback_used=True,
                    fallback_reason=fallback_reason,
                )
            return result
        except Exception as exc:
            if adapter.name != "mock" and self._config.llm_fallback_to_mock:
                mock_result = self._adapters["mock"].generate(
                    messages,
                    temperature=temperature,
                    max_tokens=max_tokens,
                    context_chunks=context_chunks,
                    metadata=metadata,
                )
                return LLMResult(
                    content=mock_result.content,
                    provider=mock_result.provider,
                    model=mock_result.model,
                    prompt_tokens=mock_result.prompt_tokens,
                    completion_tokens=mock_result.completion_tokens,
                    total_tokens=mock_result.total_tokens,
                    cached_tokens=mock_result.cached_tokens,
                    latency_ms=mock_result.latency_ms,
                    estimated_cost_usd=0.0,
                    fallback_used=True,
                    fallback_reason=f"Falha ao chamar '{adapter.name}' ({type(exc).__name__}); fallback para 'mock'.",
                )
            raise
