<?php

namespace App\Providers;

use App\Models\KbArticle;
use App\Models\PassportClient;
use App\Models\Ticket;
use App\Models\User;
use App\OAuth\JwksBuilder;
use App\OAuth\OidcBearerTokenResponse;
use App\Observability\TraceContext;
use App\Policies\KbArticlePolicy;
use App\Policies\TicketPolicy;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Controlamos explicitamente as rotas OAuth 2.1 em routes/web.php
        // para impor PKCE S256 obrigatório e rotação/rastreamento de refresh tokens.
        Passport::ignoreRoutes();
        Passport::useClientModel(PassportClient::class);
        Passport::$revokeRefreshTokenAfterUse = true;
        Passport::$implicitGrantEnabled = false;
        Passport::$passwordGrantEnabled = false;
        Passport::$deviceCodeGrantEnabled = false;

        $this->app->singleton(JwksBuilder::class);
        $this->app->scoped(TraceContext::class);

        Passport::useAuthorizationServerResponseType(
            new OidcBearerTokenResponse($this->app->make(JwksBuilder::class))
        );
    }

    public function boot(): void
    {
        Passport::tokensExpireIn(
            now()->addMinutes((int) config('passport.access_token_ttl_minutes', 15))
        );
        Passport::refreshTokensExpireIn(
            now()->addDays((int) config('passport.refresh_token_ttl_days', 14))
        );
        Passport::personalAccessTokensExpireIn(now()->addMonths(6));
        Passport::authorizationView('sso.authorize');

        Passport::tokensCan([
            'openid' => 'Autenticação via OpenID Connect (emissão de ID Token)',
            'profile' => 'Leitura de perfil do usuário (nome e papel)',
            'email' => 'Leitura do endereço de e-mail do usuário',
            'tickets:read' => 'Visualizar chamados e comentários',
            'tickets:write' => 'Criar, editar e comentar chamados',
            'kb:read' => 'Consultar artigos da Base de Conhecimento',
            'kb:write' => 'Criar e editar artigos da Base de Conhecimento',
            'sessions:manage' => 'Visualizar e revogar sessões ativas em dispositivos',
        ]);

        Gate::policy(Ticket::class, TicketPolicy::class);
        Gate::policy(KbArticle::class, KbArticlePolicy::class);

        // Permite acesso à documentação OpenAPI (/docs/api e /docs/api.json) em dev/testing
        Gate::define('viewApiDocs', function (?User $user = null): bool {
            return app()->environment(['local', 'testing']) || ($user?->isStaff() ?? false);
        });

        // Configura o esquema de autenticação JWT Bearer no documento OpenAPI 3.1 gerado pelo Scramble
        Scramble::configure()
            ->withDocumentTransformers(function (OpenApi $openApi): void {
                $openApi->secure(
                    SecurityScheme::http('bearer', 'JWT')
                );
            });
    }
}
