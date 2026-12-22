from collections import OrderedDict
from dataclasses import dataclass
import hashlib
import json
import threading
import time
from typing import Any


# Preços de referência em USD por 1 milhão de tokens (prompt, completion, cached_prompt)
MODEL_PRICING_USD_PER_1M: dict[str, dict[str, float]] = {
    # OpenAI
    "gpt-4o-mini": {"prompt": 0.15, "completion": 0.60, "cached_prompt": 0.075},
    "gpt-4o": {"prompt": 2.50, "completion": 10.00, "cached_prompt": 1.25},
    "gpt-4.1-mini": {"prompt": 0.40, "completion": 1.60, "cached_prompt": 0.10},
    # Anthropic
    "claude-3-5-haiku-latest": {"prompt": 0.80, "completion": 4.00, "cached_prompt": 0.08},
    "claude-3-5-sonnet-latest": {"prompt": 3.00, "completion": 15.00, "cached_prompt": 0.30},
    "claude-sonnet-4-20250514": {"prompt": 3.00, "completion": 15.00, "cached_prompt": 0.30},
    # Gemini
    "gemini-2.0-flash": {"prompt": 0.10, "completion": 0.40, "cached_prompt": 0.025},
    "gemini-2.5-flash": {"prompt": 0.15, "completion": 0.60, "cached_prompt": 0.0375},
    "gemini-1.5-pro": {"prompt": 1.25, "completion": 5.00, "cached_prompt": 0.3125},
    # Local / Mock
    "omnidesk-rag-mock-v1": {"prompt": 0.0, "completion": 0.0, "cached_prompt": 0.0},
}

PROVIDER_DEFAULT_PRICING_USD_PER_1M: dict[str, dict[str, float]] = {
    "openai": {"prompt": 0.15, "completion": 0.60, "cached_prompt": 0.075},
    "anthropic": {"prompt": 0.80, "completion": 4.00, "cached_prompt": 0.08},
    "gemini": {"prompt": 0.10, "completion": 0.40, "cached_prompt": 0.025},
    "mock": {"prompt": 0.0, "completion": 0.0, "cached_prompt": 0.0},
}


def calculate_cost_usd(
    provider: str,
    model: str,
    prompt_tokens: int,
    completion_tokens: int,
    cached_tokens: int = 0,
) -> float:
    """Estimate request cost in USD taking prompt cache savings into account."""
    if provider == "mock":
        return 0.0

    pricing = MODEL_PRICING_USD_PER_1M.get(
        model,
        PROVIDER_DEFAULT_PRICING_USD_PER_1M.get(provider, {"prompt": 0.0, "completion": 0.0, "cached_prompt": 0.0}),
    )
    safe_cached = max(0, min(cached_tokens, prompt_tokens))
    uncached_prompt = max(0, prompt_tokens - safe_cached)

    cost = (
        (uncached_prompt / 1_000_000) * pricing["prompt"]
        + (safe_cached / 1_000_000) * pricing["cached_prompt"]
        + (max(0, completion_tokens) / 1_000_000) * pricing["completion"]
    )
    return round(cost, 8)


@dataclass(frozen=True)
class CachedAnswer:
    answer: str
    provider: str
    model: str
    prompt_tokens: int
    completion_tokens: int
    total_tokens: int
    fallback_used: bool
    fallback_reason: str | None
    created_at: float


class PromptCache:
    """Thread-safe bounded TTL cache keyed by query + provider + retrieved chunk hashes."""

    def __init__(self, ttl_seconds: int = 300, max_entries: int = 256) -> None:
        self._ttl = max(0, ttl_seconds)
        self._max_entries = max(16, max_entries)
        self._store: OrderedDict[str, CachedAnswer] = OrderedDict()
        self._lock = threading.Lock()

    @staticmethod
    def build_key(payload: dict[str, Any]) -> str:
        canonical = json.dumps(payload, sort_keys=True, ensure_ascii=False)
        return hashlib.sha256(canonical.encode("utf-8")).hexdigest()

    def get(self, key: str) -> CachedAnswer | None:
        if self._ttl <= 0:
            return None
        now = time.monotonic()
        with self._lock:
            entry = self._store.get(key)
            if entry is None:
                return None
            if now - entry.created_at > self._ttl:
                self._store.pop(key, None)
                return None
            self._store.move_to_end(key)
            return entry

    def put(self, key: str, value: CachedAnswer) -> None:
        if self._ttl <= 0:
            return
        with self._lock:
            self._store[key] = value
            self._store.move_to_end(key)
            while len(self._store) > self._max_entries:
                self._store.popitem(last=False)

    def clear(self) -> None:
        with self._lock:
            self._store.clear()
