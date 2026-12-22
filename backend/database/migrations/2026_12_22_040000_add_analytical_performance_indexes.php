<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            -- 1) Índice parcial covering para fila ativa (backlog/aging):
            -- Cobre ~15% dos chamados ativos sem varrer histórico resolvido/fechado nem registros soft-deleted.
            CREATE INDEX IF NOT EXISTS tickets_active_backlog_sla_idx
            ON tickets (status, priority, created_at DESC)
            INCLUDE (category, assignee_id, requester_id)
            WHERE deleted_at IS NULL AND status IN ('open', 'in_progress', 'waiting_customer');

            -- 2) Índice parcial covering para métricas analíticas de SLA/MTTR (chamados resolvidos):
            -- Permite Index Only Scan em janelas temporais (30/90 dias) agrupando por prioridade e categoria.
            CREATE INDEX IF NOT EXISTS tickets_resolved_sla_idx
            ON tickets (created_at DESC, priority, category)
            INCLUDE (resolved_at, assignee_id, requester_id)
            WHERE deleted_at IS NULL AND resolved_at IS NOT NULL;

            -- 3) Índice composto parcial para drilldown de chamados por categoria/status/data:
            CREATE INDEX IF NOT EXISTS tickets_category_status_created_active_idx
            ON tickets (category, status, created_at DESC)
            WHERE deleted_at IS NULL;

            -- 4) Índice parcial covering para cálculo de First Response Time (FRT) via CTE:
            -- Localiza o primeiro comentário público (is_internal = false) de cada chamado sem acesso à heap.
            CREATE INDEX IF NOT EXISTS ticket_comments_first_public_reply_idx
            ON ticket_comments (ticket_id, created_at ASC)
            INCLUDE (author_id)
            WHERE is_internal = false;
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::unprepared(<<<'SQL'
            DROP INDEX IF EXISTS ticket_comments_first_public_reply_idx;
            DROP INDEX IF EXISTS tickets_category_status_created_active_idx;
            DROP INDEX IF EXISTS tickets_resolved_sla_idx;
            DROP INDEX IF EXISTS tickets_active_backlog_sla_idx;
        SQL);
    }
};
