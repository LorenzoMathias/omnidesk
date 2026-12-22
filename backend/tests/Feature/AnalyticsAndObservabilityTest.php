<?php

namespace Tests\Feature;

use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AnalyticsAndObservabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_sla_analytics_endpoint_requires_auth_scopes_and_scopes_results_by_role(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);
        $user1 = User::factory()->create(['role' => UserRole::User]);
        $user2 = User::factory()->create(['role' => UserRole::User]);

        // Ticket 1 (user1): urgente resolvido em 2h -> dentro do SLA (4h)
        $t1 = Ticket::query()->create([
            'title' => 'Queda de VPN urgente',
            'description' => 'Sem acesso à rede corporativa.',
            'status' => TicketStatus::Resolved,
            'priority' => TicketPriority::Urgent,
            'category' => TicketCategory::Access,
            'requester_id' => $user1->id,
            'assignee_id' => $agent->id,
            'resolved_at' => now()->subHours(3),
        ]);
        $t1->forceFill(['created_at' => now()->subHours(5)])->saveQuietly();

        $c1 = TicketComment::query()->create([
            'ticket_id' => $t1->id,
            'author_id' => $agent->id,
            'body' => 'Primeiro retorno público.',
            'is_internal' => false,
        ]);
        $c1->forceFill(['created_at' => now()->subHours(4)->subMinutes(30)])->saveQuietly();

        // Ticket 2 (user2): urgente resolvido em 10h -> fora do SLA (4h)
        $t2 = Ticket::query()->create([
            'title' => 'Erro crítico no ERP',
            'description' => 'Falha ao fechar folha.',
            'status' => TicketStatus::Resolved,
            'priority' => TicketPriority::Urgent,
            'category' => TicketCategory::Software,
            'requester_id' => $user2->id,
            'assignee_id' => $agent->id,
            'resolved_at' => now()->subHours(2),
        ]);
        $t2->forceFill(['created_at' => now()->subHours(12)])->saveQuietly();

        // Ticket 3 (user1): aberto sem responsável há 80h -> backlog > 72h
        $t3 = Ticket::query()->create([
            'title' => 'Acesso pendente ao banco',
            'description' => 'Aguardando liberação.',
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::Medium,
            'category' => TicketCategory::Infrastructure,
            'requester_id' => $user1->id,
            'assignee_id' => null,
        ]);
        $t3->forceFill(['created_at' => now()->subHours(80)])->saveQuietly();

        // Sem autenticação -> 401
        $this->getJson('/api/v1/analytics/sla')->assertUnauthorized();

        // Sem escopo tickets:read -> 403
        Passport::actingAs($user1, ['kb:read']);
        $this->getJson('/api/v1/analytics/sla')->assertForbidden();

        // Usuário comum vê apenas os próprios chamados (1 resolvido dentro do SLA, 1 aberto > 72h)
        Passport::actingAs($user1, ['tickets:read']);
        $this->getJson('/api/v1/analytics/sla?days=30')
            ->assertOk()
            ->assertJsonPath('data.scope', 'user')
            ->assertJsonPath('data.summary.resolved_tickets', 1)
            ->assertJsonPath('data.summary.within_sla_tickets', 1)
            ->assertJsonPath('data.summary.sla_compliance_pct', 100)
            ->assertJsonPath('data.summary.active_backlog_total', 1)
            ->assertJsonPath('data.summary.active_unassigned_total', 1)
            ->assertJsonPath('data.summary.active_over_72h_total', 1);

        // Admin vê consolidado global (2 resolvidos, 1 dentro do SLA = 50%)
        Passport::actingAs($admin, ['tickets:read']);
        $this->getJson('/api/v1/analytics/sla?days=30')
            ->assertOk()
            ->assertJsonPath('data.scope', 'global')
            ->assertJsonPath('data.summary.resolved_tickets', 2)
            ->assertJsonPath('data.summary.within_sla_tickets', 1)
            ->assertJsonPath('data.summary.sla_compliance_pct', 50)
            ->assertJsonPath('data.summary.active_backlog_total', 1);

        // OpenAPI 3.1 expõe automaticamente o novo endpoint analítico
        $spec = $this->getJson('/docs/api.json')->assertOk();
        $paths = array_keys($spec->json('paths', []));
        $this->assertContains('/v1/analytics/sla', $paths);
    }

    public function test_volume_seeder_command_seeds_and_cleans_only_synthetic_prefix(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);
        Ticket::query()->create([
            'code' => 'OMN-000001',
            'title' => 'Chamado real de desenvolvimento',
            'description' => 'Não deve ser removido pelo cleanup do benchmark.',
            'status' => TicketStatus::Open,
            'priority' => TicketPriority::Medium,
            'category' => TicketCategory::Other,
            'requester_id' => $user->id,
        ]);

        $this->artisan('omnidesk:seed-volume', [
            '--count' => 25,
            '--comments-ratio' => 0.4,
            '--prefix' => 'BENCH',
        ])->assertSuccessful();

        $this->assertSame(25, Ticket::withTrashed()->where('code', 'like', 'BENCH-%')->count());
        $this->assertSame(1, Ticket::withTrashed()->where('code', 'OMN-000001')->count());

        $this->artisan('omnidesk:seed-volume', [
            '--cleanup' => true,
            '--prefix' => 'BENCH',
        ])->assertSuccessful();

        $this->assertSame(0, Ticket::withTrashed()->where('code', 'like', 'BENCH-%')->count());
        $this->assertSame(1, Ticket::withTrashed()->where('code', 'OMN-000001')->count());
    }

    public function test_w3c_traceparent_is_preserved_and_propagated_to_ai_service(): void
    {
        config([
            'ai.service_url' => 'http://ai-service:8090',
            'ai.internal_token' => 'trace-test-secret',
            'otel.enabled' => false,
        ]);

        Http::fake([
            'http://ai-service:8090/v1/providers' => Http::response([
                'default_provider' => 'mock',
                'fallback_to_mock' => true,
                'providers' => [],
            ], 200),
        ]);

        $incomingTraceId = '4bf92f3577b34da6a3ce929d0e0e4736';
        $incomingParentSpanId = '00f067aa0ba902b7';
        $incomingTraceparent = "00-{$incomingTraceId}-{$incomingParentSpanId}-01";

        $user = User::factory()->create(['role' => UserRole::User]);
        Passport::actingAs($user, ['kb:read']);

        $response = $this->withHeaders([
            'traceparent' => $incomingTraceparent,
        ])->getJson('/api/v1/ai/providers');

        $response->assertOk();
        $response->assertHeader('X-Trace-Id', $incomingTraceId);

        $responseTraceparent = (string) $response->headers->get('traceparent');
        $this->assertMatchesRegularExpression(
            "/^00-{$incomingTraceId}-[0-9a-f]{16}-01$/",
            $responseTraceparent
        );

        Http::assertSent(function (HttpClientRequest $request) use ($incomingTraceId, $incomingParentSpanId): bool {
            $sentTraceparent = $request->header('traceparent')[0] ?? '';
            if (! preg_match("/^00-{$incomingTraceId}-([0-9a-f]{16})-01$/", $sentTraceparent, $matches)) {
                return false;
            }

            return $request->url() === 'http://ai-service:8090/v1/providers'
                && $matches[1] !== $incomingParentSpanId;
        });
    }
}
