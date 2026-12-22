import { Kafka, logLevel } from 'kafkajs';
import pg from 'pg';
import { buildEventId } from './eventId.js';
import { buildNotification } from './notificationBuilder.js';

const { Pool } = pg;

const KAFKA_BROKERS = (process.env.KAFKA_BROKERS ?? 'kafka:9092').split(',');
const CONSUMER_GROUP = process.env.KAFKA_GROUP_ID ?? 'omnidesk-node-notifier';
const TOPICS = (
  process.env.KAFKA_TOPICS ??
  'omnidesk.public.tickets,omnidesk.public.ticket_comments'
)
  .split(',')
  .map((t) => t.trim())
  .filter(Boolean);
const NOTIFY_ON_SNAPSHOT = process.env.NOTIFY_ON_SNAPSHOT === 'true';

const pool = new Pool({
  host: process.env.DB_HOST ?? 'pgbouncer',
  port: Number(process.env.DB_PORT ?? 6432),
  database: process.env.DB_DATABASE ?? 'omnidesk',
  user: process.env.DB_USERNAME ?? 'omnidesk',
  password: process.env.DB_PASSWORD ?? 'omnidesk_secret_dev',
  max: 5,
  idleTimeoutMillis: 30000,
});

function log(level, msg, meta = {}) {
  console.log(
    JSON.stringify({
      ts: new Date().toISOString(),
      service: 'node-notifier',
      level,
      msg,
      ...meta,
    })
  );
}

async function processMessage({ topic, partition, message }) {
  if (!message.value) {
    return;
  }

  const offset = Number(message.offset);
  let payload;
  try {
    payload = JSON.parse(message.value.toString('utf8'));
  } catch (err) {
    log('error', 'Failed to parse JSON message', { topic, partition, offset, error: err.message });
    return;
  }

  const eventId = buildEventId(payload, topic, partition, offset);
  const client = await pool.connect();

  try {
    await client.query('BEGIN');

    const inserted = await client.query(
      `INSERT INTO processed_events (consumer_group, event_id, topic, partition, "offset", processed_at)
       VALUES ($1, $2, $3, $4, $5, NOW())
       ON CONFLICT (consumer_group, event_id) DO NOTHING
       RETURNING id`,
      [CONSUMER_GROUP, eventId, topic, partition, offset]
    );

    if (inserted.rowCount === 0) {
      await client.query('COMMIT');
      log('info', 'Duplicate event skipped (idempotent)', { eventId, topic, partition, offset });
      return;
    }

    const notification = buildNotification(payload, topic, NOTIFY_ON_SNAPSHOT);

    if (notification) {
      await client.query(
        `INSERT INTO notifications (
           event_id, event_type, ticket_id, recipient_user_id,
           channel, title, message, payload, created_at
         ) VALUES ($1, $2, $3, $4, $5, $6, $7, $8::jsonb, NOW())
         ON CONFLICT (event_id) DO NOTHING`,
        [
          eventId,
          notification.eventType,
          notification.ticketId,
          notification.recipientUserId,
          notification.channel,
          notification.title,
          notification.message,
          JSON.stringify(notification.payload),
        ]
      );

      await client.query('COMMIT');
      log('info', 'Notification recorded', {
        eventId,
        eventType: notification.eventType,
        ticketId: notification.ticketId,
        channel: notification.channel,
        topic,
        partition,
        offset,
      });
    } else {
      await client.query('COMMIT');
      log('info', 'Event tracked without notification (snapshot or ignored op)', {
        eventId,
        op: payload?.op,
        topic,
        partition,
        offset,
      });
    }
  } catch (err) {
    await client.query('ROLLBACK').catch(() => {});
    log('error', 'Error processing CDC event', {
      eventId,
      topic,
      partition,
      offset,
      error: err.message,
    });
    throw err;
  } finally {
    client.release();
  }
}

async function waitForDatabase(retries = 30, delayMs = 2000) {
  for (let i = 1; i <= retries; i++) {
    try {
      await pool.query('SELECT 1');
      return;
    } catch (err) {
      log('warn', `Waiting for PostgreSQL via PgBouncer (${i}/${retries})`, { error: err.message });
      await new Promise((r) => setTimeout(r, delayMs));
    }
  }
  throw new Error('Database did not become ready in time');
}

async function start() {
  await waitForDatabase();

  const kafka = new Kafka({
    clientId: 'omnidesk-node-notifier',
    brokers: KAFKA_BROKERS,
    logLevel: logLevel.WARN,
    retry: {
      initialRetryTime: 500,
      retries: 15,
    },
  });

  const consumer = kafka.consumer({
    groupId: CONSUMER_GROUP,
    allowAutoTopicCreation: true,
  });

  await consumer.connect();
  for (const topic of TOPICS) {
    await consumer.subscribe({ topic, fromBeginning: true });
  }

  log('info', 'Node notifier consumer started', {
    brokers: KAFKA_BROKERS,
    groupId: CONSUMER_GROUP,
    topics: TOPICS,
    notifyOnSnapshot: NOTIFY_ON_SNAPSHOT,
  });

  let shuttingDown = false;
  const shutdown = async (signal) => {
    if (shuttingDown) return;
    shuttingDown = true;
    log('info', `Shutting down on ${signal}`);
    try {
      await consumer.disconnect();
      await pool.end();
    } finally {
      process.exit(0);
    }
  };

  process.on('SIGTERM', () => shutdown('SIGTERM'));
  process.on('SIGINT', () => shutdown('SIGINT'));

  await consumer.run({
    autoCommit: false,
    eachMessage: async ({ topic, partition, message }) => {
      await processMessage({ topic, partition, message });
      await consumer.commitOffsets([
        {
          topic,
          partition,
          offset: String(Number(message.offset) + 1),
        },
      ]);
    },
  });
}

start().catch((err) => {
  log('error', 'Fatal worker error', { error: err.message, stack: err.stack });
  process.exit(1);
});
