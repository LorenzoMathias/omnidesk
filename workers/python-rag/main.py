from app.config import WorkerConfig
from app.consumer import RagCdcConsumer


def main() -> None:
    config = WorkerConfig.from_env()
    consumer = RagCdcConsumer(config)
    consumer.run()


if __name__ == "__main__":
    main()
