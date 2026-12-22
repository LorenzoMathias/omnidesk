<?php

namespace App\Console\Commands;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SeedVolumeCommand extends Command
{
    protected $signature = 'omnidesk:seed-volume
        {--count=100000 : Quantidade de chamados sintéticos a inserir (suporta 500000+)}
        {--comments-ratio=0.5 : Proporção de chamados que recebem comentário público inicial (0.0 a 1.0)}
        {--batch=25000 : Tamanho de lote para inserção set-based no PostgreSQL}
        {--prefix=BENCH : Prefixo do código dos chamados sintéticos (ex.: BENCH-00000001)}
        {--connection= : Nome da conexão Laravel (padrão: conexão configurada)}
        {--database= : Sobrescreve o banco PostgreSQL alvo (útil para benchmark isolado sem CDC)}
        {--host= : Sobrescreve o host PostgreSQL ao usar --database}
        {--port= : Sobrescreve a porta PostgreSQL ao usar --database}
        {--cleanup : Remove apenas os chamados sintéticos (e seus comentários) com o prefixo informado}
        {--force : Ignora o bloqueio de segurança quando a publicação CDC do Debezium estiver ativa}';

    protected $description = 'Popula ou limpa volume massivo de chamados sintéticos (100k–500k+) para benchmark PostgreSQL sem poluir o seeder de dev.';

    public function handle(): int
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $this->option('prefix')) ?: 'BENCH');
        $connectionName = $this->resolveConnectionName();
        $db = DB::connection($connectionName);
        $driver = $db->getDriverName();

        if ((bool) $this->option('cleanup')) {
            return $this->cleanupSyntheticData($db, $prefix);
        }

        $count = max(1, (int) $this->option('count'));
        $batchSize = max(500, min(100000, (int) $this->option('batch')));
        $commentsRatio = max(0.0, min(1.0, (float) $this->option('comments-ratio')));

        if ($driver === 'pgsql' && ! (bool) $this->option('force') && $this->hasActiveDebeziumPublication($db)) {
            $this->error(
                'Publicação CDC Debezium (omnidesk_cdc_pub) detectada na tabela tickets neste banco.'
            );
            $this->warn(
                'Inserir grande volume no banco monitorado pelo Debezium gera eventos WAL em massa no Kafka e nos workers da Fase 2.'
            );
            $this->line(
                'Use um banco isolado (ex.: --database=omnidesk_bench --host=postgres --port=5432) ou passe --force se desejar prosseguir conscientemente.'
            );

            return self::FAILURE;
        }

        $startedAt = microtime(true);
        [$requesterIds, $agentIds] = $this->ensureBenchmarkUsers($db);

        $this->info(sprintf(
            'Iniciando carga de alto volume: %s chamados (driver=%s, prefixo=%s, lote=%s, comentários=%.0f%%)...',
            number_format($count),
            $driver,
            $prefix,
            number_format($batchSize),
            $commentsRatio * 100
        ));

        if ($driver === 'pgsql') {
            $insertedComments = $this->seedPostgresSetBased(
                $db,
                $count,
                $batchSize,
                $commentsRatio,
                $prefix,
                $requesterIds,
                $agentIds
            );
            $db->unprepared('ANALYZE tickets; ANALYZE ticket_comments;');
        } else {
            $insertedComments = $this->seedPortableFallback(
                $db,
                $count,
                min($batchSize, 1000),
                $commentsRatio,
                $prefix,
                $requesterIds,
                $agentIds
            );
        }

        $elapsed = round(microtime(true) - $startedAt, 2);

        $this->newLine();
        $this->info(sprintf(
            'Concluído em %.2fs: %s chamados e %s comentários sintéticos inseridos (prefixo %s-*).',
            $elapsed,
            number_format($count),
            number_format($insertedComments),
            $prefix
        ));

        return self::SUCCESS;
    }

    private function resolveConnectionName(): string
    {
        $baseConnection = (string) ($this->option('connection') ?: config('database.default'));
        $overrideDb = $this->option('database');

        if (! is_string($overrideDb) || trim($overrideDb) === '') {
            return $baseConnection;
        }

        $config = config("database.connections.{$baseConnection}", []);
        $config['database'] = trim($overrideDb);

        $host = $this->option('host');
        if (is_string($host) && trim($host) !== '') {
            $config['host'] = trim($host);
        } elseif (($config['host'] ?? null) === 'pgbouncer' && $config['database'] !== env('DB_DATABASE', 'omnidesk')) {
            // PgBouncer encaminha apenas o banco principal; bancos isolados de benchmark conectam direto no PostgreSQL.
            $config['host'] = 'postgres';
            $config['port'] = 5432;
        }

        $port = $this->option('port');
        if (is_string($port) && trim($port) !== '') {
            $config['port'] = (int) $port;
        }

        $dynamicName = 'omnidesk_volume_target';
        Config::set("database.connections.{$dynamicName}", $config);
        DB::purge($dynamicName);

        return $dynamicName;
    }

    private function hasActiveDebeziumPublication(ConnectionInterface $db): bool
    {
        try {
            $exists = $db->selectOne(
                "SELECT 1 FROM pg_publication_tables WHERE pubname = 'omnidesk_cdc_pub' AND tablename = 'tickets' LIMIT 1"
            );

            return $exists !== null;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array{0: list<int>, 1: list<int>}
     */
    private function ensureBenchmarkUsers(ConnectionInterface $db): array
    {
        $now = now()->toDateTimeString();
        $passwordHash = Hash::make('BenchMark@2026');

        $seedAccounts = [
            ['email' => 'bench.agent1@omnidesk.local', 'name' => 'Agente Benchmark 1', 'role' => UserRole::Agent->value],
            ['email' => 'bench.agent2@omnidesk.local', 'name' => 'Agente Benchmark 2', 'role' => UserRole::Agent->value],
            ['email' => 'bench.agent3@omnidesk.local', 'name' => 'Agente Benchmark 3', 'role' => UserRole::Agent->value],
            ['email' => 'bench.user1@omnidesk.local', 'name' => 'Solicitante Benchmark 1', 'role' => UserRole::User->value],
            ['email' => 'bench.user2@omnidesk.local', 'name' => 'Solicitante Benchmark 2', 'role' => UserRole::User->value],
            ['email' => 'bench.user3@omnidesk.local', 'name' => 'Solicitante Benchmark 3', 'role' => UserRole::User->value],
            ['email' => 'bench.user4@omnidesk.local', 'name' => 'Solicitante Benchmark 4', 'role' => UserRole::User->value],
            ['email' => 'bench.user5@omnidesk.local', 'name' => 'Solicitante Benchmark 5', 'role' => UserRole::User->value],
        ];

        foreach ($seedAccounts as $account) {
            $existing = $db->table('users')->where('email', $account['email'])->first(['id']);
            if ($existing === null) {
                $db->table('users')->insert([
                    'name' => $account['name'],
                    'email' => $account['email'],
                    'password' => $passwordHash,
                    'role' => $account['role'],
                    'email_verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $requesterIds = $db->table('users')
            ->whereIn('email', array_column(array_slice($seedAccounts, 3), 'email'))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $agentIds = $db->table('users')
            ->whereIn('email', array_column(array_slice($seedAccounts, 0, 3), 'email'))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        return [$requesterIds, $agentIds];
    }

    /**
     * @param  list<int>  $requesterIds
     * @param  list<int>  $agentIds
     */
    private function seedPostgresSetBased(
        ConnectionInterface $db,
        int $count,
        int $batchSize,
        float $commentsRatio,
        string $prefix,
        array $requesterIds,
        array $agentIds
    ): int {
        $existingMax = $this->resolveStartingSequence($db, $prefix);
        $requesterArray = '{'.implode(',', $requesterIds).'}';
        $agentArray = '{'.implode(',', $agentIds).'}';
        $commentThreshold = (int) round($commentsRatio * 100);
        $insertedComments = 0;

        for ($offset = 0; $offset < $count; $offset += $batchSize) {
            $from = $existingMax + $offset + 1;
            $to = $existingMax + min($count, $offset + $batchSize);

            $db->statement(<<<'SQL'
                INSERT INTO tickets (
                    code,
                    title,
                    description,
                    status,
                    priority,
                    category,
                    requester_id,
                    assignee_id,
                    resolved_at,
                    created_at,
                    updated_at,
                    deleted_at
                )
                SELECT
                    :prefix || '-' || lpad(gs::text, 8, '0') AS code,
                    (ARRAY[
                        'Falha de autenticação SSO em estação corporativa',
                        'Lentidão crítica na consulta de relatórios PostgreSQL',
                        'Erro de permissão no portal interno de atendimento',
                        'Solicitação de provisionamento de acesso VPN',
                        'Divergência de faturamento no módulo financeiro',
                        'Timeout intermitente na integração de API externa'
                    ])[1 + (gs % 6)] || ' #' || gs AS title,
                    'Registro sintético de benchmark Fase 4 para análise de planos de execução PostgreSQL (CTEs, SLA, MTTR e índices compostos/parciais). Lote ' || gs AS description,
                    status_val,
                    priority_val,
                    category_val,
                    (:requesters::bigint[])[1 + (gs % array_length(:requesters::bigint[], 1))] AS requester_id,
                    CASE
                        WHEN status_val = 'open' AND (gs % 4 = 0) THEN NULL
                        ELSE (:agents::bigint[])[1 + (gs % array_length(:agents::bigint[], 1))]
                    END AS assignee_id,
                    CASE
                        WHEN status_val IN ('resolved', 'closed') THEN
                            LEAST(
                                NOW(),
                                created_ts + make_interval(mins => (25 + ((gs * 37) % 4800))::int)
                            )
                        ELSE NULL
                    END AS resolved_at,
                    created_ts AS created_at,
                    LEAST(NOW(), created_ts + interval '2 hours') AS updated_at,
                    CASE
                        WHEN (gs % 33 = 0) THEN LEAST(NOW(), created_ts + interval '3 days')
                        ELSE NULL
                    END AS deleted_at
                FROM (
                    SELECT
                        gs,
                        CASE
                            WHEN (gs % 100) < 55 THEN 'resolved'
                            WHEN (gs % 100) < 85 THEN 'closed'
                            WHEN (gs % 100) < 91 THEN 'open'
                            WHEN (gs % 100) < 97 THEN 'in_progress'
                            ELSE 'waiting_customer'
                        END AS status_val,
                        CASE
                            WHEN (gs % 100) < 10 THEN 'urgent'
                            WHEN (gs % 100) < 30 THEN 'high'
                            WHEN (gs % 100) < 75 THEN 'medium'
                            ELSE 'low'
                        END AS priority_val,
                        (ARRAY['infrastructure', 'access', 'software', 'billing', 'other'])[1 + ((gs / 3) % 5)] AS category_val,
                        NOW() - make_interval(secs => ((gs * 7919) % (365 * 86400))::double precision) AS created_ts
                    FROM generate_series(:from_id::bigint, :to_id::bigint) AS gs
                ) AS gen
                ON CONFLICT (code) DO NOTHING
            SQL, [
                'prefix' => $prefix,
                'requesters' => $requesterArray,
                'agents' => $agentArray,
                'from_id' => $from,
                'to_id' => $to,
            ]);

            if ($commentThreshold > 0) {
                $affected = $db->affectingStatement(<<<'SQL'
                    INSERT INTO ticket_comments (
                        ticket_id,
                        author_id,
                        body,
                        is_internal,
                        created_at,
                        updated_at
                    )
                    SELECT
                        t.id,
                        COALESCE(t.assignee_id, (:agents::bigint[])[1]),
                        'Primeiro retorno do agente de suporte para triagem e diagnóstico do chamado ' || t.code,
                        false,
                        LEAST(NOW(), t.created_at + make_interval(mins => (5 + ((t.id * 17) % 360))::int)),
                        LEAST(NOW(), t.created_at + make_interval(mins => (5 + ((t.id * 17) % 360))::int))
                    FROM tickets t
                    WHERE t.code BETWEEN (:prefix || '-' || lpad(:from_id::text, 8, '0'))
                                     AND (:prefix || '-' || lpad(:to_id::text, 8, '0'))
                      AND ((t.id % 100) < :comment_threshold)
                SQL, [
                    'prefix' => $prefix,
                    'from_id' => $from,
                    'to_id' => $to,
                    'agents' => $agentArray,
                    'comment_threshold' => $commentThreshold,
                ]);

                $insertedComments += $affected;
            }

            $done = min($count, $offset + $batchSize);
            $this->line(sprintf('  -> Lote inserido: %s / %s chamados', number_format($done), number_format($count)));
        }

        return $insertedComments;
    }

    /**
     * @param  list<int>  $requesterIds
     * @param  list<int>  $agentIds
     */
    private function seedPortableFallback(
        ConnectionInterface $db,
        int $count,
        int $batchSize,
        float $commentsRatio,
        string $prefix,
        array $requesterIds,
        array $agentIds
    ): int {
        $existingMax = $this->resolveStartingSequence($db, $prefix);
        $categories = array_map(static fn (TicketCategory $c): string => $c->value, TicketCategory::cases());
        $insertedComments = 0;

        for ($offset = 0; $offset < $count; $offset += $batchSize) {
            $rows = [];
            $limit = min($count, $offset + $batchSize);
            for ($i = $offset + 1; $i <= $limit; $i++) {
                $seq = $existingMax + $i;
                $mod = $seq % 100;
                $status = match (true) {
                    $mod < 55 => TicketStatus::Resolved->value,
                    $mod < 85 => TicketStatus::Closed->value,
                    $mod < 91 => TicketStatus::Open->value,
                    $mod < 97 => TicketStatus::InProgress->value,
                    default => TicketStatus::WaitingCustomer->value,
                };
                $priority = match (true) {
                    $mod < 10 => TicketPriority::Urgent->value,
                    $mod < 30 => TicketPriority::High->value,
                    $mod < 75 => TicketPriority::Medium->value,
                    default => TicketPriority::Low->value,
                };

                $createdAt = now()->subSeconds(($seq * 7919) % (365 * 86400));
                $resolvedAt = in_array($status, [TicketStatus::Resolved->value, TicketStatus::Closed->value], true)
                    ? $createdAt->copy()->addMinutes(25 + (($seq * 37) % 4800))
                    : null;

                $rows[] = [
                    'code' => sprintf('%s-%08d', $prefix, $seq),
                    'title' => "Chamado sintético de benchmark #{$seq}",
                    'description' => "Descrição sintética de carga para análise de SLA/MTTR #{$seq}.",
                    'status' => $status,
                    'priority' => $priority,
                    'category' => $categories[(int) floor($seq / 3) % count($categories)],
                    'requester_id' => $requesterIds[$seq % count($requesterIds)],
                    'assignee_id' => ($status === TicketStatus::Open->value && $seq % 4 === 0)
                        ? null
                        : $agentIds[$seq % count($agentIds)],
                    'resolved_at' => $resolvedAt?->toDateTimeString(),
                    'created_at' => $createdAt->toDateTimeString(),
                    'updated_at' => $createdAt->copy()->addHours(2)->toDateTimeString(),
                    'deleted_at' => ($seq % 33 === 0) ? $createdAt->copy()->addDays(3)->toDateTimeString() : null,
                ];
            }

            $db->table('tickets')->insert($rows);

            if ($commentsRatio > 0) {
                $fromCode = sprintf('%s-%08d', $prefix, $existingMax + $offset + 1);
                $toCode = sprintf('%s-%08d', $prefix, $existingMax + $limit);
                $tickets = $db->table('tickets')
                    ->whereBetween('code', [$fromCode, $toCode])
                    ->get(['id', 'code', 'assignee_id', 'created_at']);

                $commentRows = [];
                $threshold = (int) round($commentsRatio * 100);
                foreach ($tickets as $ticket) {
                    if (((int) $ticket->id % 100) < $threshold) {
                        $replyAt = now()->parse((string) $ticket->created_at)->addMinutes(10 + ((int) $ticket->id % 180));
                        $commentRows[] = [
                            'ticket_id' => (int) $ticket->id,
                            'author_id' => (int) ($ticket->assignee_id ?: $agentIds[0]),
                            'body' => "Primeiro retorno do agente no chamado {$ticket->code}",
                            'is_internal' => false,
                            'created_at' => $replyAt->toDateTimeString(),
                            'updated_at' => $replyAt->toDateTimeString(),
                        ];
                    }
                }

                if ($commentRows !== []) {
                    $db->table('ticket_comments')->insert($commentRows);
                    $insertedComments += count($commentRows);
                }
            }
        }

        return $insertedComments;
    }

    private function resolveStartingSequence(ConnectionInterface $db, string $prefix): int
    {
        $like = "{$prefix}-%";
        $maxCode = $db->table('tickets')
            ->where('code', 'like', $like)
            ->max('code');

        if (! is_string($maxCode) || ! str_contains($maxCode, '-')) {
            return 0;
        }

        $parts = explode('-', $maxCode);

        return (int) end($parts);
    }

    private function cleanupSyntheticData(ConnectionInterface $db, string $prefix): int
    {
        $like = "{$prefix}-%";
        $deletedTickets = $db->table('tickets')
            ->where('code', 'like', $like)
            ->delete();

        if ($db->getDriverName() === 'pgsql') {
            $db->unprepared('ANALYZE tickets; ANALYZE ticket_comments;');
        }

        $this->info(sprintf(
            'Limpeza concluída: %s chamados sintéticos (%s-*) e seus comentários em cascata foram removidos.',
            number_format($deletedTickets),
            $prefix
        ));

        return self::SUCCESS;
    }
}
