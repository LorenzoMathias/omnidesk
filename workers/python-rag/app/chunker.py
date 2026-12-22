from dataclasses import dataclass
import hashlib
import re


@dataclass(frozen=True)
class DocumentChunk:
    chunk_index: int
    content: str
    content_hash: str
    token_estimate: int


def normalize_markdown(title: str, content: str) -> str:
    """Normalize line endings, control characters, and whitespace while keeping headings."""
    raw = f"# {title.strip()}\n\n{content}" if title else content
    text = raw.replace("\r\n", "\n").replace("\r", "\n")
    text = re.sub(r"[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]", "", text)
    lines = [re.sub(r"[ \t]+", " ", line).strip() for line in text.split("\n")]
    normalized = "\n".join(lines)
    normalized = re.sub(r"\n{3,}", "\n\n", normalized)
    return normalized.strip()


def estimate_tokens(text: str) -> int:
    """Lightweight token estimator (~4 chars/token) used for Phase 3 FinOps budgeting."""
    return max(1, (len(text) + 3) // 4)


def chunk_document(
    title: str,
    content: str,
    chunk_size: int = 500,
    chunk_overlap: int = 80,
) -> list[DocumentChunk]:
    """Split a normalized KB article into overlapping semantic chunks with SHA-256 hashes."""
    normalized = normalize_markdown(title, content)
    if not normalized:
        return []

    paragraphs = [p.strip() for p in re.split(r"\n\n+", normalized) if p.strip()]
    raw_chunks: list[str] = []
    current = ""

    for para in paragraphs:
        if len(para) > chunk_size:
            if current:
                raw_chunks.append(current)
                current = ""
            step = max(1, chunk_size - chunk_overlap)
            for start in range(0, len(para), step):
                piece = para[start : start + chunk_size].strip()
                if piece:
                    raw_chunks.append(piece)
                if start + chunk_size >= len(para):
                    break
            continue

        candidate = f"{current}\n\n{para}" if current else para
        if len(candidate) <= chunk_size:
            current = candidate
        else:
            raw_chunks.append(current)
            tail = current[-chunk_overlap:].strip() if chunk_overlap > 0 and len(current) > chunk_overlap else ""
            current = f"{tail}\n\n{para}".strip() if tail and len(tail) + len(para) + 2 <= chunk_size else para

    if current:
        raw_chunks.append(current)

    chunks: list[DocumentChunk] = []
    for idx, text in enumerate(raw_chunks):
        digest = hashlib.sha256(text.encode("utf-8")).hexdigest()
        chunks.append(
            DocumentChunk(
                chunk_index=idx,
                content=text,
                content_hash=digest,
                token_estimate=estimate_tokens(text),
            )
        )

    return chunks
