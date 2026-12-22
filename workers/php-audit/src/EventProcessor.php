<?php

declare(strict_types=1);

namespace OmniDesk\AuditWorker;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

final class EventProcessor
{
    private ?PDO $pdo = null;

    public function __construct(
        private readonly string $consumerGroup,
        private readonly string $dbHost,
        private readonly string $dbPort,
        private readonly string $dbName,
        private readonly string $dbUser,
        private readonly string $dbPassword,
    ) {}

    public function waitForDatabase(int $retries = 30, int $delaySeconds = 2): void
    {
        for ($i = 1; $i <= $retries; $i++) {
            try {
                $this->connection()->query('SELECT 1');
                return;
            } catch (PDOException $e) {
                $this->log('warn', "Waiting for PostgreSQL via PgBouncer ({$i}/{$retries})", [
                    'error' => $e->getMessage(),
                ]);
                $this->pdo = null;
                sleep($delaySeconds);
            }
        }

        throw new \RuntimeException('Database did not become ready in time.');
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function process(array $payload, string $topic, int $partition, int $offset): string
    {
        $eventId = self::buildEventId($payload, $topic, $partition, $offset);
        $source = is_array($payload['source'] ?? null) ? $payload['source'] : [];
        $before = is_array($payload['before'] ?? null) ? $payload['before'] : null;
        $after = is_array($payload['after'] ?? null) ? $payload['after'] : null;

        $opCode = (string) ($payload['op'] ?? 'unknown');
        $operation = match ($opCode) {
            'r' => 'snapshot',
            'c' => 'create',
            'u' => 'update',
            'd' => 'delete',
            default => $opCode,
        };

        $entityType = (string) ($source['table'] ?? $topic);
        $record = $after ?? $before ?? [];
        $entityId = isset($record['id']) ? (int) $record['id'] : 0;

        $actorId = $this->resolveActorId($record);
        $changedFields = $opCode === 'u' ? $this->computeDiff($before, $after) : null;
        $sourceLsn = isset($source['lsn']) && is_numeric($source['lsn']) ? (int) $source['lsn'] : null;
        $sourceTxId = isset($source['txId']) && is_numeric($source['txId']) ? (int) $source['txId'] : null;
        $occurredAt = $this->resolveOccurredAt($payload['ts_ms'] ?? $source['ts_ms'] ?? null);

        $pdo = $this->connection();

        try {
            $pdo->beginTransaction();

            $dedupStmt = $pdo->prepare(
                'INSERT INTO processed_events (consumer_group, event_id, topic, partition, "offset", processed_at)
                 VALUES (:consumer_group, :event_id, :topic, :partition, :offset, NOW())
                 ON CONFLICT (consumer_group, event_id) DO NOTHING
                 RETURNING id'
            );
            $dedupStmt->execute([
                ':consumer_group' => $this->consumerGroup,
                ':event_id' => $eventId,
                ':topic' => $topic,
                ':partition' => $partition,
                ':offset' => $offset,
            ]);

            if ($dedupStmt->fetchColumn() === false) {
                $pdo->commit();
                $this->log('info', 'Duplicate audit event skipped (idempotent)', [
                    'event_id' => $eventId,
                    'topic' => $topic,
                    'partition' => $partition,
                    'offset' => $offset,
                ]);
                return 'skipped';
            }

            $auditStmt = $pdo->prepare(
                'INSERT INTO audit_logs (
                    event_id, entity_type, entity_id, operation, actor_id,
                    before_data, after_data, changed_fields,
                    source_lsn, source_tx_id, occurred_at, recorded_at
                 ) VALUES (
                    :event_id, :entity_type, :entity_id, :operation, :actor_id,
                    :before_data, :after_data, :changed_fields,
                    :source_lsn, :source_tx_id, :occurred_at, NOW()
                 )
                 ON CONFLICT (event_id) DO NOTHING'
            );

            $auditStmt->execute([
                ':event_id' => $eventId,
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':operation' => $operation,
                ':actor_id' => $actorId,
                ':before_data' => $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                ':after_data' => $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                ':changed_fields' => $changedFields !== null ? json_encode($changedFields, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
                ':source_lsn' => $sourceLsn,
                ':source_tx_id' => $sourceTxId,
                ':occurred_at' => $occurredAt,
            ]);

            $pdo->commit();

            $this->log('info', 'Immutable audit entry recorded', [
                'event_id' => $eventId,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'operation' => $operation,
                'changed_keys' => $changedFields !== null ? array_keys($changedFields) : [],
                'topic' => $topic,
                'partition' => $partition,
                'offset' => $offset,
            ]);

            return 'recorded';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Reset broken PgBouncer/Postgres connection so next retry reconnects cleanly
            $this->pdo = null;
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function buildEventId(array $payload, string $topic, int $partition, int $offset): string
    {
        $source = is_array($payload['source'] ?? null) ? $payload['source'] : [];
        $record = is_array($payload['after'] ?? null)
            ? $payload['after']
            : (is_array($payload['before'] ?? null) ? $payload['before'] : []);

        $recordId = isset($record['id']) ? (string) $record['id'] : 'unknown';
        $table = (string) ($source['table'] ?? $topic);
        $op = (string) ($payload['op'] ?? 'unknown');
        $lsn = $source['lsn'] ?? null;
        $txId = $source['txId'] ?? null;
        $snapshot = (string) ($source['snapshot'] ?? 'false');

        if ($snapshot !== 'false' && $lsn !== null) {
            return "snap:{$table}:{$recordId}:lsn:{$lsn}";
        }

        if ($lsn !== null) {
            $txPart = $txId !== null ? (string) $txId : 'none';
            return "wal:{$table}:{$op}:{$recordId}:lsn:{$lsn}:tx:{$txPart}";
        }

        return "kafka:{$topic}:{$partition}:{$offset}";
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function computeDiff(?array $before, ?array $after): array
    {
        $before ??= [];
        $after ??= [];
        $diff = [];

        $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
        foreach ($keys as $key) {
            $oldVal = $before[$key] ?? null;
            $newVal = $after[$key] ?? null;
            if ($oldVal !== $newVal) {
                $diff[$key] = ['from' => $oldVal, 'to' => $newVal];
            }
        }

        return $diff;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function resolveActorId(array $record): ?int
    {
        foreach (['author_id', 'assignee_id', 'requester_id'] as $field) {
            if (isset($record[$field]) && is_numeric($record[$field])) {
                return (int) $record[$field];
            }
        }

        return null;
    }

    private function resolveOccurredAt(mixed $tsMs): string
    {
        if (is_numeric($tsMs)) {
            $seconds = (int) floor(((float) $tsMs) / 1000);
            return (new DateTimeImmutable('@' . $seconds))
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:sP');
        }

        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:sP');
    }

    private function connection(): PDO
    {
        if ($this->pdo === null) {
            $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', $this->dbHost, $this->dbPort, $this->dbName);
            $this->pdo = new PDO($dsn, $this->dbUser, $this->dbPassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                // Obrigatório para PgBouncer em modo transaction
                PDO::ATTR_EMULATE_PREPARES => true,
                PDO::ATTR_PERSISTENT => false,
            ]);
        }

        return $this->pdo;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function log(string $level, string $message, array $meta = []): void
    {
        echo json_encode(array_merge([
            'ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'service' => 'php-audit',
            'level' => $level,
            'msg' => $message,
        ], $meta), JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
}
