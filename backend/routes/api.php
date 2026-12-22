<?php

use App\Http\Controllers\Api\V1\KbArticleController;
use App\Http\Controllers\Api\V1\TicketCommentController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\TouchUserSession;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');

Route::prefix('v1')
    ->as('api.v1.')
    ->middleware(['auth:api', TouchUserSession::class])
    ->group(function (): void {
        // Sessões ativas & Logout em outros dispositivos
        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::post('/sessions/revoke-others', [SessionController::class, 'revokeOthers'])->name('sessions.revoke_others');
        Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
        Route::post('/auth/logout', [SessionController::class, 'logout'])->name('auth.logout');

        // Chamados (Tickets) e Comentários
        Route::apiResource('tickets', TicketController::class);
        Route::post('/tickets/{ticket}/comments', [TicketCommentController::class, 'store'])
            ->name('tickets.comments.store');

        // Base de Conhecimento (KB Articles)
        Route::apiResource('kb/articles', KbArticleController::class)
            ->parameters(['articles' => 'article']);
    });
