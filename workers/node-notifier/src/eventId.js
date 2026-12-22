/**
 * Builds a deterministic idempotency key for a Debezium PostgreSQL CDC message.
 * Deduplicates across both consumer offset resets and Kafka replays.
 */
export function buildEventId(payload, topic, partition, offset) {
  const source = payload?.source ?? {};
  const record = payload?.after ?? payload?.before ?? {};
  const recordId = record?.id ?? 'unknown';
  const table = source?.table ?? topic;
  const op = payload?.op ?? 'unknown';
  const lsn = source?.lsn;
  const txId = source?.txId;
  const snapshot = String(source?.snapshot ?? 'false');

  if (snapshot !== 'false' && lsn !== undefined && lsn !== null) {
    return `snap:${table}:${recordId}:lsn:${lsn}`;
  }

  if (lsn !== undefined && lsn !== null) {
    return `wal:${table}:${op}:${recordId}:lsn:${lsn}:tx:${txId ?? 'none'}`;
  }

  return `kafka:${topic}:${partition}:${offset}`;
}
