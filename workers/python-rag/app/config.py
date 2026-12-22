from dataclasses import dataclass
import os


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
        )
