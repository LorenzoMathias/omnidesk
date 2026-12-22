<?php

namespace Database\Seeders;

use App\Enums\KbArticleStatus;
use App\Enums\TicketCategory;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\KbArticle;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@omnidesk.local'],
            [
                'name' => 'Ana Silva (Admin)',
                'password' => 'OmniDesk@2026',
                'role' => UserRole::Admin,
                'email_verified_at' => now(),
            ]
        );

        $agent = User::query()->updateOrCreate(
            ['email' => 'agent@omnidesk.local'],
            [
                'name' => 'Bruno Costa (Agente)',
                'password' => 'OmniDesk@2026',
                'role' => UserRole::Agent,
                'email_verified_at' => now(),
            ]
        );

        $user = User::query()->updateOrCreate(
            ['email' => 'user@omnidesk.local'],
            [
                'name' => 'Carla Mendes (Usuária)',
                'password' => 'OmniDesk@2026',
                'role' => UserRole::User,
                'email_verified_at' => now(),
            ]
        );

        $ticket1 = Ticket::query()->firstOrCreate(
            ['code' => 'OMN-000001'],
            [
                'title' => 'Erro de autenticação VPN corporativa após troca de senha',
                'description' => 'Após atualizar a senha no SSO corporativo, o cliente VPN retorna erro de credenciais inválidas ao tentar conectar na rede interna.',
                'status' => TicketStatus::InProgress,
                'priority' => TicketPriority::High,
                'category' => TicketCategory::Access,
                'requester_id' => $user->id,
                'assignee_id' => $agent->id,
            ]
        );

        if ($ticket1->comments()->count() === 0) {
            TicketComment::query()->create([
                'ticket_id' => $ticket1->id,
                'author_id' => $agent->id,
                'body' => 'Estou verificando a sincronização de sessões ativas do seu usuário no provedor SSO. Em alguns minutos retorno com o status.',
                'is_internal' => false,
            ]);
        }

        Ticket::query()->firstOrCreate(
            ['code' => 'OMN-000002'],
            [
                'title' => 'Solicitação de acesso ao ambiente de staging PostgreSQL',
                'description' => 'Necessito de permissão somente leitura no banco de staging via PgBouncer para análise de planos de execução.',
                'status' => TicketStatus::Open,
                'priority' => TicketPriority::Medium,
                'category' => TicketCategory::Infrastructure,
                'requester_id' => $user->id,
                'assignee_id' => null,
            ]
        );

        Ticket::query()->firstOrCreate(
            ['code' => 'OMN-000003'],
            [
                'title' => 'Lentidão na geração de relatórios mensais',
                'description' => 'Os relatórios financeiros do último trimestre estão levando mais de 40 segundos para concluir.',
                'status' => TicketStatus::Resolved,
                'priority' => TicketPriority::Urgent,
                'category' => TicketCategory::Software,
                'requester_id' => $admin->id,
                'assignee_id' => $agent->id,
                'resolved_at' => now()->subHours(4),
            ]
        );

        KbArticle::query()->firstOrCreate(
            ['slug' => 'como-configurar-sso-oauth21-pkce'],
            [
                'title' => 'Como funciona a autenticação SSO (OAuth 2.1 + PKCE) no OmniDesk',
                'content' => "## Visão Geral\n\nO OmniDesk utiliza OAuth 2.1 com Authorization Code + PKCE (S256 obrigatório) e OpenID Connect.\n\n### Boas práticas\n- Os Access Tokens JWT possuem vida curta (15 minutos).\n- A cada renovação, o Refresh Token é rotacionado e o anterior é imediatamente invalidado.\n- Caso suspeite de acesso indevido, utilize a tela **Sessões Ativas** para desconectar outros dispositivos mantendo sua sessão atual.",
                'category' => 'security',
                'status' => KbArticleStatus::Published,
                'author_id' => $admin->id,
                'published_at' => now()->subDays(2),
            ]
        );

        KbArticle::query()->firstOrCreate(
            ['slug' => 'solucao-problemas-vpn-apos-troca-senha'],
            [
                'title' => 'Solução de problemas na VPN corporativa após atualização de senha',
                'content' => "## Passo a passo\n\n1. Encerre todas as sessões antigas na tela de **Sessões Ativas**.\n2. Limpe o cache de credenciais do cliente VPN.\n3. Refaça o login utilizando o fluxo SSO corporativo.\n\nCaso o problema persista, abra um chamado na categoria **Acesso**.",
                'category' => 'access',
                'status' => KbArticleStatus::Published,
                'author_id' => $agent->id,
                'published_at' => now()->subDay(),
            ]
        );
    }
}
