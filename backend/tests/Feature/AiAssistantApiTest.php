<?php

namespace Tests\Feature;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\AiRequest;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AiAssistantApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_endpoints_require_authentication_and_oauth_scopes(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);
        $ticket = Ticket::query()->create([
            'title' => 'Erro na VPN corporativa',
            'description' => 'Falha ao conectar na VPN após troca de senha no SSO.',
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::High,
            'category' => TicketCategory::Access,
            'requester_id' => $user->id,
        ]);

        // Sem autenticação -> 401
        $this->postJson('/api/v1/ai/ask', ['question' => 'Como resolver VPN?'])->assertUnauthorized();
        $this->postJson("/api/v1/tickets/{$ticket->id}/ai-suggest")->assertUnauthorized();
        $this->getJson('/api/v1/ai/usage')->assertUnauthorized();
        $this->getJson('/api/v1/ai/providers')->assertUnauthorized();

        // Token sem escopo kb:read -> 403
        Passport::actingAs($user, ['tickets:read']);
        $this->postJson('/api/v1/ai/ask', ['question' => 'Como resolver VPN?'])->assertForbidden();
        $this->postJson("/api/v1/tickets/{$ticket->id}/ai-suggest")->assertForbidden();
        $this->getJson('/api/v1/ai/usage')->assertForbidden();
        $this->getJson('/api/v1/ai/providers')->assertForbidden();

        // Token apenas com kb:read (sem tickets:read) não pode acessar ticket ai-suggest -> 403
        Passport::actingAs($user, ['kb:read']);
        $this->postJson("/api/v1/tickets/{$ticket->id}/ai-suggest")->assertForbidden();
    }

    public function test_ai_ask_forwards_internal_token_and_returns_rag_response_with_sources_and_finops(): void
    {
        config([
            'ai.service_url' => 'http://ai-service:8090',
            'ai.internal_token' => 'test-internal-secret',
        ]);

        Http::fake([
            'http://ai-service:8090/v1/rag/ask' => Http::response([
                'request_id' => 42,
                'answer' => 'Encerre todas as sessões antigas na tela de Sessões Ativas [Fonte 1].',
                'sources' => [
                    [
                        'article_id' => 2,
                        'article_slug' => 'solucao-problemas-vpn-apos-troca-senha',
                        'article_title' => 'Solução de problemas na VPN corporativa',
                        'article_category' => 'access',
                        'chunk_index' => 0,
                        'score' => 0.91,
                        'excerpt' => '1. Encerre todas as sessões antigas na tela de Sessões Ativas.',
                    ],
                ],
                'finops' => [
                    'provider' => 'mock',
                    'requested_provider' => 'auto',
                    'model' => 'omnidesk-rag-mock-v1',
                    'prompt_tokens' => 210,
                    'completion_tokens' => 64,
                    'total_tokens' => 274,
                    'cached_tokens' => 0,
                    'cache_hit' => false,
                    'fallback_used' => false,
                    'fallback_reason' => null,
                    'latency_ms' => 12,
                    'estimated_cost_usd' => 0.0,
                ],
                'retrieval' => [
                    'mode' => 'hybrid_jsonb_fts',
                    'candidates_evaluated' => 4,
                    'sources_returned' => 1,
                    'embedding_provider' => 'local',
                    'embedding_model' => 'omnidesk-local-hash-v1-384d',
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['role' => UserRole::User]);
        Passport::actingAs($user, ['kb:read']);

        $response = $this->postJson('/api/v1/ai/ask', [
            'question' => 'Como corrigir erro de VPN após trocar senha?',
            'provider' => 'auto',
            'top_k' => 3,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('data.request_id', 42)
            ->assertJsonPath('data.finops.provider', 'mock')
            ->assertJsonPath('data.sources.0.article_slug', 'solucao-problemas-vpn-apos-troca-senha');

        Http::assertSent(function (HttpClientRequest $request) use ($user): bool {
            return $request->url() === 'http://ai-service:8090/v1/rag/ask'
                && $request->hasHeader('X-Internal-Token', 'test-internal-secret')
                && $request['user_id'] === $user->id
                && $request['top_k'] === 3;
        });
    }

    public function test_ticket_ai_suggest_enforces_ticket_policy_and_hides_internal_comments_from_non_staff(): void
    {
        config([
            'ai.service_url' => 'http://ai-service:8090',
            'ai.internal_token' => 'test-internal-secret',
        ]);

        Http::fake([
            'http://ai-service:8090/v1/rag/ticket-suggest' => Http::response([
                'request_id' => 99,
                'answer' => 'Sugestão baseada na KB [Fonte 1].',
                'sources' => [],
                'finops' => [
                    'provider' => 'mock',
                    'requested_provider' => 'auto',
                    'model' => 'omnidesk-rag-mock-v1',
                    'prompt_tokens' => 180,
                    'completion_tokens' => 50,
                    'total_tokens' => 230,
                    'cached_tokens' => 0,
                    'cache_hit' => false,
                    'fallback_used' => false,
                    'fallback_reason' => null,
                    'latency_ms' => 15,
                    'estimated_cost_usd' => 0.0,
                ],
                'retrieval' => [
                    'mode' => 'hybrid_jsonb_fts',
                    'candidates_evaluated' => 2,
                    'sources_returned' => 0,
                    'embedding_provider' => 'local',
                    'embedding_model' => 'omnidesk-local-hash-v1-384d',
                ],
            ], 200),
        ]);

        $requester = User::factory()->create(['role' => UserRole::User]);
        $otherUser = User::factory()->create(['role' => UserRole::User]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $ticket = Ticket::query()->create([
            'title' => 'Erro de autenticação VPN corporativa',
            'description' => 'Cliente VPN retorna credenciais inválidas após troca de senha.',
            'status' => TicketStatus::InProgress,
            'priority' => TicketPriority::High,
            'category' => TicketCategory::Access,
            'requester_id' => $requester->id,
            'assignee_id' => $agent->id,
        ]);

        TicketComment::query()->create([
            'ticket_id' => $ticket->id,
            'author_id' => $agent->id,
            'body' => 'SEGREDO INTERNO: credencial LDAP pendente de sync.',
            'is_internal' => true,
        ]);

        TicketComment::query()->create([
            'ticket_id' => $ticket->id,
            'author_id' => $agent->id,
            'body' => 'Estamos analisando seu acesso VPN.',
            'is_internal' => false,
        ]);

        // Outro usuário não pode pedir sugestão em chamado de terceiros -> 403
        Passport::actingAs($otherUser, ['tickets:read', 'kb:read']);
        $this->postJson("/api/v1/tickets/{$ticket->id}/ai-suggest")->assertForbidden();

        // Solicitante pode pedir sugestão, mas notas internas NÃO podem ser enviadas ao serviço de IA
        Passport::actingAs($requester, ['tickets:read', 'kb:read']);
        $this->postJson("/api/v1/tickets/{$ticket->id}/ai-suggest")->assertOk();

        Http::assertSent(function (HttpClientRequest $request): bool {
            $comments = $request['comments'] ?? [];
            $bodies = array_column($comments, 'body');

            return $request->url() === 'http://ai-service:8090/v1/rag/ticket-suggest'
                && $request->hasHeader('X-Internal-Token', 'test-internal-secret')
                && count($bodies) === 1
                && ! in_array('SEGREDO INTERNO: credencial LDAP pendente de sync.', $bodies, true);
        });

        // Agente (staff) pode incluir notas internas no contexto da sugestão
        Passport::actingAs($agent, ['tickets:read', 'kb:read']);
        $this->postJson("/api/v1/tickets/{$ticket->id}/ai-suggest")->assertOk();

        Http::assertSent(function (HttpClientRequest $request) use ($agent): bool {
            $comments = $request['comments'] ?? [];

            return $request['user_id'] === $agent->id && count($comments) === 2;
        });
    }

    public function test_finops_usage_endpoint_scopes_data_by_role_and_openapi_exposes_ai_routes(): void
    {
        $user1 = User::factory()->create(['role' => UserRole::User]);
        $user2 = User::factory()->create(['role' => UserRole::User]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        AiRequest::query()->create([
            'user_id' => $user1->id,
            'action' => 'ask',
            'provider' => 'mock',
            'model' => 'omnidesk-rag-mock-v1',
            'prompt_tokens' => 100,
            'completion_tokens' => 40,
            'total_tokens' => 140,
            'cached_tokens' => 0,
            'cache_hit' => false,
            'fallback_used' => false,
            'latency_ms' => 20,
            'estimated_cost_usd' => 0.0,
            'sources_count' => 1,
            'status' => 'success',
        ]);

        AiRequest::query()->create([
            'user_id' => $user2->id,
            'action' => 'ticket_suggest',
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'prompt_tokens' => 300,
            'completion_tokens' => 120,
            'total_tokens' => 420,
            'cached_tokens' => 100,
            'cache_hit' => true,
            'fallback_used' => false,
            'latency_ms' => 180,
            'estimated_cost_usd' => 0.0001095,
            'sources_count' => 2,
            'status' => 'success',
        ]);

        // Usuário comum vê apenas o próprio consumo
        Passport::actingAs($user1, ['kb:read']);
        $this->getJson('/api/v1/ai/usage')
            ->assertOk()
            ->assertJsonPath('data.scope', 'user')
            ->assertJsonPath('data.total_requests', 1)
            ->assertJsonPath('data.total_tokens', 140);

        // Admin vê consolidado global
        Passport::actingAs($admin, ['kb:read']);
        $this->getJson('/api/v1/ai/usage')
            ->assertOk()
            ->assertJsonPath('data.scope', 'global')
            ->assertJsonPath('data.total_requests', 2)
            ->assertJsonPath('data.total_tokens', 560)
            ->assertJsonPath('data.cache_hits', 1);

        // OpenAPI 3.1 expõe automaticamente todas as rotas novas da Fase 3
        $spec = $this->getJson('/docs/api.json')->assertOk();
        $paths = array_keys($spec->json('paths', []));
        $this->assertContains('/v1/ai/providers', $paths);
        $this->assertContains('/v1/ai/ask', $paths);
        $this->assertContains('/v1/ai/usage', $paths);
        $this->assertContains('/v1/tickets/{ticket}/ai-suggest', $paths);
    }

    public function test_ai_ask_handles_ai_service_error_gracefully(): void
    {
        config([
            'ai.service_url' => 'http://ai-service:8090',
            'ai.internal_token' => 'test-internal-secret',
        ]);

        Http::fake([
            'http://ai-service:8090/v1/rag/ask' => Http::response(['detail' => 'Internal error'], 500),
        ]);

        $user = User::factory()->create(['role' => UserRole::User]);
        Passport::actingAs($user, ['kb:read']);

        $this->postJson('/api/v1/ai/ask', [
            'question' => 'Teste de indisponibilidade do serviço de IA',
        ])->assertStatus(502);
    }
}
