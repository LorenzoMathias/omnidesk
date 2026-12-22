<?php

namespace Tests\Feature;

use App\Enums\KbArticleStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\KbArticle;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class TicketAndKbApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_tickets_crud_comments_and_role_scoping(): void
    {
        $user1 = User::factory()->create(['role' => UserRole::User]);
        $user2 = User::factory()->create(['role' => UserRole::User]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        // Usuário 1 cria chamado
        Passport::actingAs($user1, ['tickets:read', 'tickets:write']);
        $created = $this->postJson('/api/v1/tickets', [
            'title' => 'Falha ao acessar painel financeiro',
            'description' => 'O sistema retorna erro 500 ao abrir a aba de faturas mensais.',
            'priority' => 'high',
            'category' => 'software',
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'high');

        $ticketId = (int) $created->json('data.id');

        // Usuário 2 não visualiza chamado de Usuário 1
        Passport::actingAs($user2, ['tickets:read']);
        $this->getJson('/api/v1/tickets')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/tickets/{$ticketId}")->assertForbidden();

        // Agente visualiza todos os chamados, adiciona nota interna + comentário público e resolve
        Passport::actingAs($agent, ['tickets:read', 'tickets:write']);
        $this->getJson('/api/v1/tickets?priority=high')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/tickets/{$ticketId}/comments", [
            'body' => 'Nota interna: verificado pool do PgBouncer.',
            'is_internal' => true,
        ])->assertCreated()->assertJsonPath('data.is_internal', true);

        $this->postJson("/api/v1/tickets/{$ticketId}/comments", [
            'body' => 'Problema corrigido, pode testar novamente.',
            'is_internal' => false,
        ])->assertCreated()->assertJsonPath('data.is_internal', false);

        $this->patchJson("/api/v1/tickets/{$ticketId}", [
            'status' => TicketStatus::Resolved->value,
            'assignee_id' => $agent->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved')
            ->assertJsonPath('data.assignee.id', $agent->id);

        // Usuário 1 vê o detalhe sem enxergar a nota interna
        Passport::actingAs($user1, ['tickets:read']);
        $this->getJson("/api/v1/tickets/{$ticketId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.comments')
            ->assertJsonPath('data.comments.0.is_internal', false);

        // Usuário 1 pode excluir o próprio chamado (soft delete) com scope tickets:write
        Passport::actingAs($user1, ['tickets:read', 'tickets:write']);
        $this->deleteJson("/api/v1/tickets/{$ticketId}")->assertOk();
        $this->assertSoftDeleted(Ticket::class, ['id' => $ticketId]);
    }

    public function test_kb_articles_crud_and_permissions(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        // Usuário final não pode criar artigos
        Passport::actingAs($user, ['kb:read', 'kb:write']);
        $this->postJson('/api/v1/kb/articles', [
            'title' => 'Tentativa não autorizada',
            'content' => 'Conteúdo com mais de vinte caracteres para passar na validação.',
        ])->assertForbidden();

        // Agente cria um rascunho e um publicado
        Passport::actingAs($agent, ['kb:read', 'kb:write']);
        $draft = $this->postJson('/api/v1/kb/articles', [
            'title' => 'Rascunho interno de arquitetura',
            'content' => 'Documentação técnica interna em elaboração sobre PgBouncer.',
            'category' => 'infrastructure',
            'status' => KbArticleStatus::Draft->value,
        ])->assertCreated();

        $published = $this->postJson('/api/v1/kb/articles', [
            'title' => 'Guia de login com SSO PKCE',
            'content' => 'Passo a passo completo para autenticar usando OAuth 2.1 e PKCE.',
            'category' => 'security',
            'status' => KbArticleStatus::Published->value,
        ])->assertCreated();

        // Usuário final vê apenas publicados
        Passport::actingAs($user, ['kb:read']);
        $this->getJson('/api/v1/kb/articles')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/kb/articles/'.$draft->json('data.id'))->assertForbidden();
        $this->getJson('/api/v1/kb/articles/'.$published->json('data.id'))->assertOk();

        // Apenas Admin pode excluir
        Passport::actingAs($agent, ['kb:write']);
        $this->deleteJson('/api/v1/kb/articles/'.$published->json('data.id'))->assertForbidden();

        Passport::actingAs($admin, ['kb:write']);
        $this->deleteJson('/api/v1/kb/articles/'.$published->json('data.id'))->assertOk();
        $this->assertSoftDeleted(KbArticle::class, ['id' => $published->json('data.id')]);
    }

    public function test_openapi_specification_exposes_all_v1_routes(): void
    {
        $response = $this->getJson('/docs/api.json');

        $response->assertOk();
        $paths = array_keys($response->json('paths', []));

        $this->assertContains('/health', $paths);
        $this->assertContains('/v1/sessions', $paths);
        $this->assertContains('/v1/sessions/revoke-others', $paths);
        $this->assertContains('/v1/tickets', $paths);
        $this->assertContains('/v1/tickets/{ticket}/comments', $paths);
        $this->assertContains('/v1/kb/articles', $paths);
    }
}
