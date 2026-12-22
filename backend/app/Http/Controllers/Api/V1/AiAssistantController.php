<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AiServiceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AiAskRequest;
use App\Http\Requests\TicketAiSuggestRequest;
use App\Models\AiRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\AiAssistantClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AiAssistantController extends Controller
{
    public function __construct(
        private readonly AiAssistantClient $aiClient,
    ) {}

    /**
     * Listar provedores LLM disponíveis e estado de configuração no serviço de IA.
     */
    public function providers(): JsonResponse
    {
        try {
            $result = $this->aiClient->providers();
        } catch (AiServiceException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Consultar o Assistente de IA (RAG) sobre a Base de Conhecimento publicada.
     *
     * Retorna a resposta fundamentada, fontes citadas da KB e métricas FinOps da requisição.
     */
    public function ask(AiAskRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        try {
            $result = $this->aiClient->ask([
                'question' => $validated['question'],
                'user_id' => $user->id,
                'provider' => $validated['provider'] ?? 'auto',
                'model' => $validated['model'] ?? null,
                'category' => $validated['category'] ?? null,
                'top_k' => $validated['top_k'] ?? 4,
            ]);
        } catch (AiServiceException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Gerar sugestão de resposta para um chamado específico utilizando RAG sobre a Base de Conhecimento.
     *
     * Aplica a mesma política de acesso do chamado e omite notas internas para usuários não-staff.
     */
    public function suggestForTicket(TicketAiSuggestRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $ticket);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $commentsQuery = $ticket->comments()->with('author')->latest()->limit(5);
        if (! $user->isStaff()) {
            $commentsQuery->where('is_internal', false);
        }

        $comments = $commentsQuery
            ->get()
            ->reverse()
            ->values()
            ->map(static fn ($comment): array => [
                'author_name' => (string) ($comment->author?->name ?? 'Usuário'),
                'body' => (string) $comment->body,
            ])
            ->all();

        try {
            $result = $this->aiClient->suggestForTicket([
                'ticket_id' => $ticket->id,
                'ticket_code' => $ticket->code,
                'title' => $ticket->title,
                'description' => $ticket->description,
                'category' => $ticket->category->value,
                'priority' => $ticket->priority->value,
                'status' => $ticket->status->value,
                'comments' => $comments,
                'user_id' => $user->id,
                'provider' => $validated['provider'] ?? 'auto',
                'model' => $validated['model'] ?? null,
                'top_k' => $validated['top_k'] ?? 4,
            ]);
        } catch (AiServiceException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], $exception->statusCode);
        }

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Consultar resumo FinOps (tokens, latência média, cache hit rate e custo estimado em USD).
     *
     * Staff visualiza métricas consolidadas de todo o ambiente; usuários finais visualizam apenas suas próprias chamadas.
     */
    public function usage(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $baseQuery = AiRequest::query();
        if (! $user->isStaff()) {
            $baseQuery->where('user_id', $user->id);
        }

        $summaryRow = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total_requests')
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) as total_prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) as total_completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(cached_tokens), 0) as total_cached_tokens')
            ->selectRaw('COALESCE(SUM(CASE WHEN cache_hit THEN 1 ELSE 0 END), 0) as cache_hits')
            ->selectRaw('COALESCE(AVG(latency_ms), 0) as avg_latency_ms')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as total_cost_usd')
            ->first();

        $byProvider = (clone $baseQuery)
            ->select('provider', 'model')
            ->selectRaw('COUNT(*) as requests')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COALESCE(SUM(estimated_cost_usd), 0) as total_cost_usd')
            ->selectRaw('COALESCE(AVG(latency_ms), 0) as avg_latency_ms')
            ->groupBy('provider', 'model')
            ->orderByDesc('requests')
            ->get()
            ->map(static fn ($row): array => [
                'provider' => (string) $row->provider,
                'model' => (string) $row->model,
                'requests' => (int) $row->requests,
                'total_tokens' => (int) $row->total_tokens,
                'total_cost_usd' => round((float) $row->total_cost_usd, 8),
                'avg_latency_ms' => (int) round((float) $row->avg_latency_ms),
            ])
            ->all();

        $totalRequests = (int) ($summaryRow?->total_requests ?? 0);
        $cacheHits = (int) ($summaryRow?->cache_hits ?? 0);

        return response()->json([
            'data' => [
                'scope' => $user->isStaff() ? 'global' : 'user',
                'total_requests' => $totalRequests,
                'total_prompt_tokens' => (int) ($summaryRow?->total_prompt_tokens ?? 0),
                'total_completion_tokens' => (int) ($summaryRow?->total_completion_tokens ?? 0),
                'total_tokens' => (int) ($summaryRow?->total_tokens ?? 0),
                'total_cached_tokens' => (int) ($summaryRow?->total_cached_tokens ?? 0),
                'cache_hits' => $cacheHits,
                'cache_hit_rate' => $totalRequests > 0 ? round($cacheHits / $totalRequests, 4) : 0.0,
                'avg_latency_ms' => (int) round((float) ($summaryRow?->avg_latency_ms ?? 0)),
                'total_cost_usd' => round((float) ($summaryRow?->total_cost_usd ?? 0), 8),
                'by_provider' => $byProvider,
            ],
        ]);
    }
}
