<?php

use App\Http\Controllers\Api\V1\AiAssistantController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\KbArticleController;
use App\Http\Controllers\Api\V1\TicketCommentController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\TouchUserSession;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Middleware\CheckToken;

Route::get('/health', HealthController::class)->name('api.health');

Route::prefix('v1')
    ->as('api.v1.')
    ->middleware(['auth:api', TouchUserSession::class])
    ->group(function (): void {
        // Logout do dispositivo atual (permitido para qualquer token válido)
        Route::post('/auth/logout', [SessionController::class, 'logout'])->name('auth.logout');

        // Sessões ativas & Logout em outros dispositivos
        Route::middleware(CheckToken::using('sessions:manage'))->group(function (): void {
            Route::get('/sessions', [SessionController::class, 'index'])->name('sessions.index');
            Route::post('/sessions/revoke-others', [SessionController::class, 'revokeOthers'])->name('sessions.revoke_others');
            Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
        });

        // Chamados (Tickets) e Comentários
        Route::middleware(CheckToken::using('tickets:read'))->group(function (): void {
            Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
            Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
            Route::get('/analytics/sla', [AnalyticsController::class, 'sla'])->name('analytics.sla');
        });

        Route::middleware(CheckToken::using('tickets:write'))->group(function (): void {
            Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
            Route::match(['put', 'patch'], '/tickets/{ticket}', [TicketController::class, 'update'])->name('tickets.update');
            Route::delete('/tickets/{ticket}', [TicketController::class, 'destroy'])->name('tickets.destroy');
            Route::post('/tickets/{ticket}/comments', [TicketCommentController::class, 'store'])
                ->name('tickets.comments.store');
        });

        // Base de Conhecimento (KB Articles)
        Route::middleware(CheckToken::using('kb:read'))->group(function (): void {
            Route::get('/kb/articles', [KbArticleController::class, 'index'])->name('articles.index');
            Route::get('/kb/articles/{article}', [KbArticleController::class, 'show'])->name('articles.show');
        });

        Route::middleware(CheckToken::using('kb:write'))->group(function (): void {
            Route::post('/kb/articles', [KbArticleController::class, 'store'])->name('articles.store');
            Route::match(['put', 'patch'], '/kb/articles/{article}', [KbArticleController::class, 'update'])->name('articles.update');
            Route::delete('/kb/articles/{article}', [KbArticleController::class, 'destroy'])->name('articles.destroy');
        });

        // Assistente de IA, RAG & FinOps (Fase 3)
        Route::middleware(CheckToken::using('kb:read'))->group(function (): void {
            Route::get('/ai/providers', [AiAssistantController::class, 'providers'])->name('ai.providers');
            Route::post('/ai/ask', [AiAssistantController::class, 'ask'])->name('ai.ask');
            Route::get('/ai/usage', [AiAssistantController::class, 'usage'])->name('ai.usage');
        });

        Route::middleware(CheckToken::using('tickets:read', 'kb:read'))->group(function (): void {
            Route::post('/tickets/{ticket}/ai-suggest', [AiAssistantController::class, 'suggestForTicket'])
                ->name('tickets.ai_suggest');
        });
    });
