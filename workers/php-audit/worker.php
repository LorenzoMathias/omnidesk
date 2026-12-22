<?php

declare(strict_types=1);

require_once __DIR__ . '/src/EventProcessor.php';

use OmniDesk\AuditWorker\EventProcessor;

$brokers = getenv('KAFKA_BROKERS') ?: 'kafka:9092';
$groupId = getenv('KAFKA_GROUP_ID') ?: 'omnidesk-php-audit';
$topicsEnv = getenv('KAFKA_TOPICS')
    ?: 'omnidesk.public.tickets,omnidesk.public.ticket_comments,omnidesk.public.kb_articles';
$topics = array_values(array_filter(array_map('trim', explode(',', $topicsEnv))));

$processor = new EventProcessor(
    consumerGroup: $groupId,
    dbHost: getenv('DB_HOST') ?: 'pgbouncer',
    dbPort: getenv('DB_PORT') ?: '6432',
    dbName: getenv('DB_DATABASE') ?: 'omnidesk',
    dbUser: getenv('DB_USERNAME') ?: 'omnidesk',
    dbPassword: getenv('DB_PASSWORD') ?: 'omnidesk_secret_dev',
);

$processor->waitForDatabase();

$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$running, $processor): void {
        $processor->log('info', 'Received SIGTERM, shutting down gracefully');
        $running = false;
    });
    pcntl_signal(SIGINT, static function () use (&$running, $processor): void {
        $processor->log('info', 'Received SIGINT, shutting down gracefully');
        $running = false;
    });
}

$conf = new RdKafka\Conf();
$conf->set('metadata.broker.list', $brokers);
$conf->set('group.id', $groupId);
$conf->set('auto.offset.reset', 'earliest');
$conf->set('enable.auto.commit', 'false');
$conf->set('enable.partition.eof', 'false');
$conf->set('socket.timeout.ms', '10000');

$consumer = new RdKafka\KafkaConsumer($conf);
$consumer->subscribe($topics);

$processor->log('info', 'PHP audit consumer started', [
    'brokers' => $brokers,
    'group_id' => $groupId,
    'topics' => $topics,
]);

while ($running) {
    $message = $consumer->consume(1000);

    switch ($message->err) {
        case RD_KAFKA_RESP_ERR_NO_ERROR:
            if ($message->payload === null || $message->payload === '') {
                $consumer->commit($message);
                break;
            }

            try {
                $decoded = json_decode($message->payload, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $processor->log('error', 'Failed to decode JSON payload', [
                    'topic' => $message->topic_name,
                    'partition' => $message->partition,
                    'offset' => $message->offset,
                    'error' => $e->getMessage(),
                ]);
                $consumer->commit($message);
                break;
            }

            if (is_array($decoded)) {
                try {
                    $processor->process($decoded, $message->topic_name, $message->partition, $message->offset);
                    $consumer->commit($message);
                } catch (Throwable $e) {
                    $processor->log('error', 'Error recording audit event (offset not committed)', [
                        'topic' => $message->topic_name,
                        'partition' => $message->partition,
                        'offset' => $message->offset,
                        'error' => $e->getMessage(),
                    ]);
                    sleep(2);
                }
            }
            break;

        case RD_KAFKA_RESP_ERR__TIMED_OUT:
        case RD_KAFKA_RESP_ERR__PARTITION_EOF:
            break;

        default:
            $processor->log('warn', 'Kafka consumer error', [
                'code' => $message->err,
                'error' => $message->errstr(),
            ]);
            sleep(1);
            break;
    }
}

$consumer->close();
$processor->log('info', 'PHP audit consumer stopped cleanly');
