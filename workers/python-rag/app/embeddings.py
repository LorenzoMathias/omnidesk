from abc import ABC, abstractmethod
from dataclasses import dataclass
import hashlib
import math
import re
import unicodedata

import httpx

from app.config import WorkerConfig

PT_STOPWORDS = {
    "a", "as", "o", "os", "um", "uma", "uns", "umas",
    "de", "da", "do", "das", "dos", "em", "na", "no", "nas", "nos",
    "para", "por", "com", "sem", "sob", "sobre", "entre", "ate",
    "e", "ou", "mas", "que", "se", "ao", "aos", "como", "mais",
    "meu", "minha", "seu", "sua", "nao", "sim", "foi", "ser", "esta",
    "the", "and", "for", "with", "from", "that", "this", "are", "was",
}


@dataclass(frozen=True)
class EmbeddingResult:
    vector: list[float]
    provider: str
    model: str
    dimensions: int


def strip_accents(text: str) -> str:
    decomposed = unicodedata.normalize("NFKD", text)
    return "".join(ch for ch in decomposed if not unicodedata.combining(ch))


def tokenize_text(text: str) -> list[str]:
    normalized = strip_accents(text.lower())
    raw_tokens = re.findall(r"[a-z0-9]{2,}", normalized)
    return [tok for tok in raw_tokens if tok not in PT_STOPWORDS]


def cosine_similarity(vec_a: list[float], vec_b: list[float]) -> float:
    if not vec_a or not vec_b or len(vec_a) != len(vec_b):
        return 0.0
    dot = sum(a * b for a, b in zip(vec_a, vec_b))
    norm_a = math.sqrt(sum(a * a for a in vec_a))
    norm_b = math.sqrt(sum(b * b for b in vec_b))
    if norm_a == 0.0 or norm_b == 0.0:
        return 0.0
    return max(0.0, min(1.0, (dot / (norm_a * norm_b) + 1.0) / 2.0 if dot < 0 else dot / (norm_a * norm_b)))


def _l2_normalize(vector: list[float]) -> list[float]:
    norm = math.sqrt(sum(v * v for v in vector))
    if norm <= 1e-12:
        return vector
    return [round(v / norm, 6) for v in vector]


def _project_or_pad(vector: list[float], target_dim: int) -> list[float]:
    if len(vector) == target_dim:
        return _l2_normalize(vector)
    if len(vector) > target_dim:
        return _l2_normalize(vector[:target_dim])
    return _l2_normalize(vector + [0.0] * (target_dim - len(vector)))


class EmbeddingProvider(ABC):
    name: str
    model: str
    dimensions: int

    @abstractmethod
    def embed(self, text: str) -> EmbeddingResult:
        raise NotImplementedError


class LocalDeterministicEmbeddingProvider(EmbeddingProvider):
    """Deterministic feature-hashing embedding (word + stem + char trigram), zero external keys."""

    def __init__(self, dimensions: int = 384) -> None:
        self.name = "local"
        self.model = f"omnidesk-local-hash-v1-{dimensions}d"
        self.dimensions = dimensions

    def embed(self, text: str) -> EmbeddingResult:
        tokens = tokenize_text(text)
        vec = [0.0] * self.dimensions

        def add_feature(feature: str, weight: float) -> None:
            digest = hashlib.blake2b(feature.encode("utf-8"), digest_size=8).digest()
            raw_int = int.from_bytes(digest[:4], "little")
            idx = raw_int % self.dimensions
            sign = 1.0 if (digest[4] & 1) == 0 else -1.0
            vec[idx] += sign * weight

        for i, token in enumerate(tokens):
            add_feature(f"w:{token}", 2.0)
            if len(token) >= 5:
                add_feature(f"s:{token[:5]}", 1.2)
            if len(token) >= 4:
                for start in range(0, len(token) - 2):
                    add_feature(f"c:{token[start : start + 3]}", 0.35)
            if i + 1 < len(tokens):
                add_feature(f"b:{token}_{tokens[i + 1]}", 1.1)

        normalized = _l2_normalize(vec)
        return EmbeddingResult(
            vector=normalized,
            provider=self.name,
            model=self.model,
            dimensions=self.dimensions,
        )


class OpenAIEmbeddingProvider(EmbeddingProvider):
    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self.name = "openai"
        self.model = config.openai_embedding_model
        self.dimensions = config.embedding_dimensions
        self._fallback = LocalDeterministicEmbeddingProvider(config.embedding_dimensions)

    def embed(self, text: str) -> EmbeddingResult:
        if not self._config.openai_api_key:
            return self._fallback.embed(text)
        try:
            payload: dict[str, object] = {
                "model": self.model,
                "input": text[:8000],
            }
            if self.model.startswith("text-embedding-3"):
                payload["dimensions"] = self.dimensions
            with httpx.Client(timeout=self._config.llm_timeout_seconds) as client:
                response = client.post(
                    f"{self._config.openai_base_url}/embeddings",
                    headers={
                        "Authorization": f"Bearer {self._config.openai_api_key}",
                        "Content-Type": "application/json",
                    },
                    json=payload,
                )
                response.raise_for_status()
                data = response.json()
                raw_vec = [float(x) for x in data["data"][0]["embedding"]]
                return EmbeddingResult(
                    vector=_project_or_pad(raw_vec, self.dimensions),
                    provider=self.name,
                    model=self.model,
                    dimensions=self.dimensions,
                )
        except Exception:
            if self._config.llm_fallback_to_mock:
                return self._fallback.embed(text)
            raise


class GeminiEmbeddingProvider(EmbeddingProvider):
    def __init__(self, config: WorkerConfig) -> None:
        self._config = config
        self.name = "gemini"
        self.model = config.gemini_embedding_model
        self.dimensions = config.embedding_dimensions
        self._fallback = LocalDeterministicEmbeddingProvider(config.embedding_dimensions)

    def embed(self, text: str) -> EmbeddingResult:
        if not self._config.gemini_api_key:
            return self._fallback.embed(text)
        try:
            url = (
                f"{self._config.gemini_base_url}/models/{self.model}:embedContent"
                f"?key={self._config.gemini_api_key}"
            )
            with httpx.Client(timeout=self._config.llm_timeout_seconds) as client:
                response = client.post(
                    url,
                    json={
                        "model": f"models/{self.model}",
                        "content": {"parts": [{"text": text[:8000]}]},
                        "outputDimensionality": self.dimensions,
                    },
                )
                response.raise_for_status()
                data = response.json()
                raw_vec = [float(x) for x in data["embedding"]["values"]]
                return EmbeddingResult(
                    vector=_project_or_pad(raw_vec, self.dimensions),
                    provider=self.name,
                    model=self.model,
                    dimensions=self.dimensions,
                )
        except Exception:
            if self._config.llm_fallback_to_mock:
                return self._fallback.embed(text)
            raise


class EmbeddingProviderFactory:
    @staticmethod
    def create(config: WorkerConfig) -> EmbeddingProvider:
        provider = (config.embedding_provider or "local").lower()
        if provider == "openai" and config.openai_api_key:
            return OpenAIEmbeddingProvider(config)
        if provider == "gemini" and config.gemini_api_key:
            return GeminiEmbeddingProvider(config)
        return LocalDeterministicEmbeddingProvider(dimensions=config.embedding_dimensions)
