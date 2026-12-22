<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TicketAnalyticsService
{
    /**
     * Metas de SLA (em horas) por prioridade de chamado.
     *
     * @var array<string, int>
     */
    public const SLA_TARGET_HOURS = [
        'urgent' => 4,
        'high' => 12,
        'medium' => 24,
        'low' => 72,
    ];

    /**
     * @param  array{days?: int, category?: string|null, priority?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function getSlaMetrics(User $user, array $filters = []): array
    {
        $days = max(1, min(365, (int) ($filters['days'] ?? 90)));
        $category = isset($filters['category']) && $filters['category'] !== '' ? (string) $filters['category'] : null;
        $priority = isset($filters['priority']) && $filters['priority'] !== '' ? (string) $filters['priority'] : null;
        $requesterId = $user->isStaff() ? null : $user->id;
        $since = Carbon::now()->subDays($days)->toDateTimeString();

        $slaByPriorityCategory = $this->querySlaComplianceByPriorityAndCategory($since, $category, $priority, $requesterId);
        $activeBacklog = $this->queryActiveBacklogAging($category, $priority, $requesterId);
        $firstResponse = $this->queryFirstResponseMetrics($since, $category, $priority, $requesterId);

        $totalResolved = 0;
        $totalWithinSla = 0;
        $weightedMttrSum = 0.0;

        foreach ($slaByPriorityCategory as $row) {
            $totalResolved += $row['resolved_count'];
            $totalWithinSla += $row['within_sla_count'];
            $weightedMttrSum += $row['avg_mttr_hours'] * $row['resolved_count'];
        }

        $activeTotal = array_sum(array_column($activeBacklog, 'open_count'));
        $unassignedTotal = array_sum(array_column($activeBacklog, 'unassigned_count'));
        $over72hTotal = array_sum(array_column($activeBacklog, 'over_72h'));

        return [
            'scope' => $user->isStaff() ? 'global' : 'user',
            'window_days' => $days,
            'filters' => [
                'category' => $category,
                'priority' => $priority,
            ],
            'sla_targets_hours' => self::SLA_TARGET_HOURS,
            'summary' => [
                'resolved_tickets' => $totalResolved,
                'within_sla_tickets' => $totalWithinSla,
                'sla_compliance_pct' => $totalResolved > 0
                    ? round(($totalWithinSla / $totalResolved) * 100, 2)
                    : 100.0,
                'avg_mttr_hours' => $totalResolved > 0
                    ? round($weightedMttrSum / $totalResolved, 2)
                    : 0.0,
                'active_backlog_total' => $activeTotal,
                'active_unassigned_total' => $unassignedTotal,
                'active_over_72h_total' => $over72hTotal,
                'avg_first_response_minutes' => $firstResponse['avg_first_response_minutes'],
                'first_response_coverage_pct' => $firstResponse['first_response_coverage_pct'],
            ],
            'sla_by_priority_category' => $slaByPriorityCategory,
            'active_backlog_aging' => $activeBacklog,
        ];
    }

    /**
     * Consulta analítica com CTE para SLA compliance, MTTR médio e P95 por prioridade e categoria.
     *
     * @return list<array<string, mixed>>
     */
    private function querySlaComplianceByPriorityAndCategory(
        string $since,
        ?string $category,
        ?string $priority,
        ?int $requesterId
    ): array {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $bindings = ['since' => $since];
        $extraWhere = $this->buildOptionalFilters($category, $priority, $requesterId, $bindings);

        $durationHoursExpr = $isPgsql
            ? 'EXTRACT(EPOCH FROM (resolved_at - created_at)) / 3600.0'
            : '(julianday(resolved_at) - julianday(created_at)) * 24.0';

        $avgMttrExpr = $isPgsql
            ? 'ROUND((AVG(resolution_hours))::numeric, 2)'
            : 'ROUND(AVG(resolution_hours), 2)';

        $p95Expr = $isPgsql
            ? 'ROUND((percentile_cont(0.95) WITHIN GROUP (ORDER BY resolution_hours))::numeric, 2)'
            : 'ROUND(MAX(resolution_hours), 2)';

        $sql = <<<SQL
            WITH windowed_resolved AS (
                SELECT
                    priority,
                    category,
                    CASE priority
                        WHEN 'urgent' THEN 4
                        WHEN 'high' THEN 12
                        WHEN 'medium' THEN 24
                        ELSE 72
                    END AS sla_target_hours,
                    {$durationHoursExpr} AS resolution_hours
                FROM tickets
                WHERE deleted_at IS NULL
                  AND resolved_at IS NOT NULL
                  AND created_at >= :since
                  {$extraWhere}
            ),
            evaluated AS (
                SELECT
                    priority,
                    category,
                    sla_target_hours,
                    resolution_hours,
                    CASE WHEN resolution_hours <= sla_target_hours THEN 1 ELSE 0 END AS within_sla
                FROM windowed_resolved
                WHERE resolution_hours >= 0
            )
            SELECT
                priority,
                category,
                sla_target_hours,
                COUNT(*) AS resolved_count,
                SUM(within_sla) AS within_sla_count,
                {$avgMttrExpr} AS avg_mttr_hours,
                {$p95Expr} AS p95_mttr_hours
            FROM evaluated
            GROUP BY priority, category, sla_target_hours
            ORDER BY sla_target_hours ASC, category ASC
        SQL;

        $rows = DB::select($sql, $bindings);

        return array_map(static function (object $row): array {
            $resolved = (int) $row->resolved_count;
            $within = (int) $row->within_sla_count;

            return [
                'priority' => (string) $row->priority,
                'category' => (string) $row->category,
                'sla_target_hours' => (int) $row->sla_target_hours,
                'resolved_count' => $resolved,
                'within_sla_count' => $within,
                'sla_compliance_pct' => $resolved > 0 ? round(($within / $resolved) * 100, 2) : 100.0,
                'avg_mttr_hours' => round((float) $row->avg_mttr_hours, 2),
                'p95_mttr_hours' => round((float) $row->p95_mttr_hours, 2),
            ];
        }, $rows);
    }

    /**
     * Consulta analítica com CTE para aging do backlog ativo (beneficia-se do índice parcial tickets_active_backlog_sla_idx).
     *
     * @return list<array<string, mixed>>
     */
    private function queryActiveBacklogAging(?string $category, ?string $priority, ?int $requesterId): array
    {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $bindings = [
            'cutoff_24h' => Carbon::now()->subHours(24)->toDateTimeString(),
            'cutoff_72h' => Carbon::now()->subHours(72)->toDateTimeString(),
        ];
        $extraWhere = $this->buildOptionalFilters($category, $priority, $requesterId, $bindings);

        $ageHoursExpr = $isPgsql
            ? 'EXTRACT(EPOCH FROM (NOW() - created_at)) / 3600.0'
            : "(julianday('now') - julianday(created_at)) * 24.0";

        $avgAgeExpr = $isPgsql
            ? 'ROUND((AVG(age_hours))::numeric, 2)'
            : 'ROUND(AVG(age_hours), 2)';

        $sql = <<<SQL
            WITH active_backlog AS (
                SELECT
                    status,
                    priority,
                    assignee_id,
                    created_at,
                    {$ageHoursExpr} AS age_hours
                FROM tickets
                WHERE deleted_at IS NULL
                  AND status IN ('open', 'in_progress', 'waiting_customer')
                  {$extraWhere}
            )
            SELECT
                status,
                priority,
                COUNT(*) AS open_count,
                SUM(CASE WHEN assignee_id IS NULL THEN 1 ELSE 0 END) AS unassigned_count,
                SUM(CASE WHEN created_at >= :cutoff_24h THEN 1 ELSE 0 END) AS under_24h,
                SUM(CASE WHEN created_at < :cutoff_24h AND created_at >= :cutoff_72h THEN 1 ELSE 0 END) AS between_24h_72h,
                SUM(CASE WHEN created_at < :cutoff_72h THEN 1 ELSE 0 END) AS over_72h,
                {$avgAgeExpr} AS avg_age_hours
            FROM active_backlog
            GROUP BY status, priority
            ORDER BY status ASC, priority ASC
        SQL;

        $rows = DB::select($sql, $bindings);

        return array_map(static fn (object $row): array => [
            'status' => (string) $row->status,
            'priority' => (string) $row->priority,
            'open_count' => (int) $row->open_count,
            'unassigned_count' => (int) $row->unassigned_count,
            'under_24h' => (int) $row->under_24h,
            'between_24h_72h' => (int) $row->between_24h_72h,
            'over_72h' => (int) $row->over_72h,
            'avg_age_hours' => round((float) $row->avg_age_hours, 2),
        ], $rows);
    }

    /**
     * Consulta analítica com CTE para First Response Time (FRT) usando comentários públicos (is_internal = false).
     *
     * @return array{avg_first_response_minutes: float, first_response_coverage_pct: float}
     */
    private function queryFirstResponseMetrics(
        string $since,
        ?string $category,
        ?string $priority,
        ?int $requesterId
    ): array {
        $isPgsql = DB::getDriverName() === 'pgsql';
        $bindings = ['since' => $since];
        $extraWhere = $this->buildOptionalFilters($category, $priority, $requesterId, $bindings, 't');

        $frtMinutesExpr = $isPgsql
            ? 'EXTRACT(EPOCH FROM (fr.first_reply_at - rt.created_at)) / 60.0'
            : '(julianday(fr.first_reply_at) - julianday(rt.created_at)) * 1440.0';

        $avgFrtExpr = $isPgsql
            ? "COALESCE(ROUND((AVG(CASE WHEN fr.first_reply_at >= rt.created_at THEN {$frtMinutesExpr} END))::numeric, 2), 0)"
            : "COALESCE(ROUND(AVG(CASE WHEN fr.first_reply_at >= rt.created_at THEN {$frtMinutesExpr} END), 2), 0)";

        $isInternalFalse = $isPgsql ? 'false' : '0';

        $sql = <<<SQL
            WITH recent_tickets AS (
                SELECT t.id, t.created_at
                FROM tickets t
                WHERE t.deleted_at IS NULL
                  AND t.created_at >= :since
                  {$extraWhere}
            ),
            first_public_replies AS (
                SELECT
                    tc.ticket_id,
                    MIN(tc.created_at) AS first_reply_at
                FROM ticket_comments tc
                INNER JOIN recent_tickets rt ON rt.id = tc.ticket_id
                WHERE tc.is_internal = {$isInternalFalse}
                GROUP BY tc.ticket_id
            )
            SELECT
                COUNT(rt.id) AS total_tickets,
                COUNT(fr.ticket_id) AS replied_tickets,
                {$avgFrtExpr} AS avg_frt_minutes
            FROM recent_tickets rt
            LEFT JOIN first_public_replies fr ON fr.ticket_id = rt.id
        SQL;

        $row = DB::selectOne($sql, $bindings);
        $totalTickets = (int) ($row?->total_tickets ?? 0);
        $repliedTickets = (int) ($row?->replied_tickets ?? 0);

        return [
            'avg_first_response_minutes' => round((float) ($row?->avg_frt_minutes ?? 0.0), 2),
            'first_response_coverage_pct' => $totalTickets > 0
                ? round(($repliedTickets / $totalTickets) * 100, 2)
                : 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $bindings
     */
    private function buildOptionalFilters(
        ?string $category,
        ?string $priority,
        ?int $requesterId,
        array &$bindings,
        string $tableAlias = ''
    ): string {
        $prefix = $tableAlias !== '' ? "{$tableAlias}." : '';
        $clauses = [];

        if ($category !== null) {
            $clauses[] = "AND {$prefix}category = :category";
            $bindings['category'] = $category;
        }

        if ($priority !== null) {
            $clauses[] = "AND {$prefix}priority = :priority";
            $bindings['priority'] = $priority;
        }

        if ($requesterId !== null) {
            $clauses[] = "AND {$prefix}requester_id = :requester_id";
            $bindings['requester_id'] = $requesterId;
        }

        return implode(' ', $clauses);
    }
}
