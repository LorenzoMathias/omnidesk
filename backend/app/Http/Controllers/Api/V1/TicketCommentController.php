<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketCommentRequest;
use App\Http\Resources\TicketCommentResource;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TicketCommentController extends Controller
{
    /**
     * Adicionar um comentário em um chamado.
     */
    public function store(StoreTicketCommentRequest $request, Ticket $ticket): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $ticket);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $comment = $ticket->comments()->create([
            'author_id' => $user->id,
            'body' => $validated['body'],
            'is_internal' => $user->isStaff() ? (bool) ($validated['is_internal'] ?? false) : false,
        ]);

        $comment->load('author');

        return (new TicketCommentResource($comment))
            ->response()
            ->setStatusCode(201);
    }
}
