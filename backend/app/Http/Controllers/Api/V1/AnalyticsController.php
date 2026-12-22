<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\TicketSlaAnalyticsRequest;
use App\Models\User;
use App\Services\TicketAnalyticsService;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly TicketAnalyticsService $analyticsService,
    ) {}

    /**
     * Consultar métricas analíticas de SLA, MTTR, First Response Time (FRT) e aging do backlog ativo.
     *
     * Utiliza CTEs otimizadas com índices compostos/parciais no PostgreSQL.
     * Staff visualiza métricas globais; usuários comuns visualizam métricas restritas aos seus próprios chamados.
     */
    public function sla(TicketSlaAnalyticsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $metrics = $this->analyticsService->getSlaMetrics($user, [
            'days' => isset($validated['days']) ? (int) $validated['days'] : 90,
            'category' => $validated['category'] ?? null,
            'priority' => $validated['priority'] ?? null,
        ]);

        return response()->json([
            'data' => $metrics,
        ]);
    }
}
