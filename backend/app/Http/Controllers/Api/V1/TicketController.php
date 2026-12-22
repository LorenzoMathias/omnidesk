<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    /**
     * Listar chamados (tickets) com paginação e filtros.
     *
     * Usuários finais visualizam apenas seus próprios chamados; agentes e administradores visualizam todos.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $query = Ticket::query()
            ->with(['requester', 'assignee'])
            ->withCount($this->commentsCountRelation($user));

        if (! $user->isStaff()) {
            $query->where('requester_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('priority')) {
            $query->where('priority', (string) $request->query('priority'));
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);

        return TicketResource::collection(
            $query->latest()->paginate($perPage)
        );
    }

    /**
     * Abrir um novo chamado (ticket).
     */
    public function store(StoreTicketRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $ticket = Ticket::query()->create([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'status' => TicketStatus::Open,
            'priority' => $validated['priority'] ?? TicketPriority::Medium,
            'category' => $validated['category'] ?? TicketCategory::Other,
            'requester_id' => $user->id,
        ]);

        $ticket->load(['requester', 'assignee'])->loadCount($this->commentsCountRelation($user));

        return (new TicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Visualizar detalhes de um chamado específico com comentários.
     */
    public function show(Request $request, Ticket $ticket): TicketResource
    {
        Gate::forUser($request->user())->authorize('view', $ticket);

        /** @var User $user */
        $user = $request->user();

        $ticket->load([
            'requester',
            'assignee',
            'comments' => function ($query) use ($user): void {
                if (! $user->isStaff()) {
                    $query->where('is_internal', false);
                }
                $query->with('author');
            },
        ])->loadCount($this->commentsCountRelation($user));

        return new TicketResource($ticket);
    }

    /**
     * Atualizar um chamado existente (status, prioridade, categoria, atribuição ou texto).
     */
    public function update(UpdateTicketRequest $request, Ticket $ticket): TicketResource
    {
        Gate::forUser($request->user())->authorize('update', $ticket);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        // Apenas agentes/admins podem atribuir tickets a terceiros
        if (! $user->isStaff()) {
            unset($validated['assignee_id']);
        }

        if (isset($validated['status'])) {
            $newStatus = TicketStatus::from($validated['status']);
            if ($newStatus === TicketStatus::Resolved && $ticket->resolved_at === null) {
                $validated['resolved_at'] = now();
            } elseif ($newStatus !== TicketStatus::Resolved && $newStatus !== TicketStatus::Closed) {
                $validated['resolved_at'] = null;
            }
        }

        $ticket->fill($validated)->save();
        $ticket->load(['requester', 'assignee'])->loadCount($this->commentsCountRelation($user));

        return new TicketResource($ticket);
    }

    /**
     * Remover (soft delete) um chamado.
     */
    public function destroy(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::forUser($request->user())->authorize('delete', $ticket);

        $ticket->delete();

        return response()->json([
            'message' => 'Chamado removido com sucesso.',
        ]);
    }

    /**
     * Impede que `comments_count` vaze a contagem de notas internas para usuários não-staff.
     *
     * @return array<string, \Closure>|string
     */
    private function commentsCountRelation(User $user): array|string
    {
        if ($user->isStaff()) {
            return 'comments';
        }

        return [
            'comments' => static function ($query): void {
                $query->where('is_internal', false);
            },
        ];
    }
}
