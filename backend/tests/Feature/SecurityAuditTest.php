<?php

namespace Tests\Feature;

use App\Enums\KbArticleStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\KbArticle;
use App\Models\PassportClient;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserSession;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    private PassportClient $publicClient;

    private const REGISTERED_REDIRECT_URI = 'http://localhost:3000/auth/callback';

    private const SECOND_REGISTERED_REDIRECT_URI = 'http://localhost:3000/auth/callback-alt';

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicClient = new PassportClient;
        $this->publicClient->id = '01950000-0000-7000-8000-000000000001';
        $this->publicClient->forceFill([
            'name' => 'OmniDesk Web Portal',
            'secret' => null,
            'provider' => 'users',
            'redirect_uris' => [
                self::REGISTERED_REDIRECT_URI,
                self::SECOND_REGISTERED_REDIRECT_URI,
            ],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
        ])->save();
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function s256Challenge(string $verifier): string
    {
        return $this->base64UrlEncode(hash('sha256', $verifier, true));
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): string
    {
        $remainder = strlen($encoded) % 4;
        if ($remainder > 0) {
            $encoded .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode(strtr($encoded, '-_', '+/'), true) ?: '';
    }

    /**
     * Reconstructs an RSA public key PEM purely from JWK (n, e) parameters (RFC 7517 / RFC 5280),
     * without touching local filesystem key files.
     */
    private function jwkToPem(string $modulusN, string $exponentE): string
    {
        $nBytes = $this->base64UrlDecode($modulusN);
        $eBytes = $this->base64UrlDecode($exponentE);

        $rsaPublicKey = $this->asn1Sequence(
            $this->asn1Integer($nBytes).$this->asn1Integer($eBytes)
        );

        // AlgorithmIdentifier: rsaEncryption (1.2.840.113549.1.1.1) + NULL
        $algorithmIdentifier = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03".$this->asn1Length(strlen($rsaPublicKey) + 1)."\x00".$rsaPublicKey;

        $spki = $this->asn1Sequence($algorithmIdentifier.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($spki), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
    }

    private function asn1Integer(string $unsignedBytes): string
    {
        $unsignedBytes = ltrim($unsignedBytes, "\x00");
        if ($unsignedBytes === '') {
            $unsignedBytes = "\x00";
        }
        if (ord($unsignedBytes[0]) > 0x7F) {
            $unsignedBytes = "\x00".$unsignedBytes;
        }

        return "\x02".$this->asn1Length(strlen($unsignedBytes)).$unsignedBytes;
    }

    private function asn1Sequence(string $payload): string
    {
        return "\x30".$this->asn1Length(strlen($payload)).$payload;
    }

    private function asn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xFF).$bytes;
            $length >>= 8;
        }

        return chr(0x80 | strlen($bytes)).$bytes;
    }

    /**
     * Requests an OAuth 2.1 authorization_code via /oauth/authorize for a given verifier/challenge.
     */
    private function requestAuthorizationCode(
        User $user,
        string $codeChallenge,
        string $scope = 'openid profile email tickets:read tickets:write kb:read kb:write sessions:manage',
        ?string $nonce = null,
        string $redirectUri = self::REGISTERED_REDIRECT_URI,
    ): string {
        $params = [
            'client_id' => $this->publicClient->id,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $scope,
            'state' => 'state-'.Str::random(20),
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ];

        if ($nonce !== null) {
            $params['nonce'] = $nonce;
        }

        $response = $this->actingAs($user, 'web')->get('/oauth/authorize?'.http_build_query($params));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertNotEmpty($query['code'] ?? null, "Authorization code não foi emitido em {$location}");

        return (string) $query['code'];
    }

    /**
     * Completes a full OAuth 2.1 Authorization Code + PKCE S256 login.
     *
     * @return array{access_token: string, refresh_token: string, id_token: string}
     */
    private function performPkceLogin(
        User $user,
        string $scope = 'openid profile email tickets:read tickets:write kb:read kb:write sessions:manage',
        ?string $nonce = null,
        string $userAgent = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0.0.0 Safari/537.36',
    ): array {
        $verifier = Str::random(64);
        $code = $this->requestAuthorizationCode(
            user: $user,
            codeChallenge: $this->s256Challenge($verifier),
            scope: $scope,
            nonce: $nonce,
        );

        $tokenResponse = $this->withHeaders(['User-Agent' => $userAgent])->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ])->assertOk();

        return [
            'access_token' => (string) $tokenResponse->json('access_token'),
            'refresh_token' => (string) $tokenResponse->json('refresh_token'),
            'id_token' => (string) $tokenResponse->json('id_token', ''),
        ];
    }

    // =========================================================================
    // 1. PKCE e OAuth 2.1 (Adversarial)
    // =========================================================================

    public function test_oauth21_rejects_missing_short_overlong_invalid_and_tampered_code_verifiers(): void
    {
        $user = User::factory()->create();

        // 1a) code_verifier ausente
        $validVerifier = Str::random(64);
        $codeMissing = $this->requestAuthorizationCode($user, $this->s256Challenge($validVerifier));

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $codeMissing,
        ])->assertStatus(400);

        // 1b) code_verifier curto (< 43 chars), mesmo quando o SHA-256 dele gera challenge de 43 chars!
        $shortVerifier = 'too-short-12345';
        $codeShort = $this->requestAuthorizationCode($user, $this->s256Challenge($shortVerifier));

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $codeShort,
            'code_verifier' => $shortVerifier,
        ])->assertStatus(400);

        // 1c) Fronteira inferior: exatamente 42 chars (RFC 7636 exige 43..128)
        $boundary42 = str_repeat('a', 42);
        $code42 = $this->requestAuthorizationCode($user, $this->s256Challenge($boundary42));

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $code42,
            'code_verifier' => $boundary42,
        ])->assertStatus(400);

        // 1d) Fronteira superior: 129 chars (> 128)
        $overlong129 = str_repeat('b', 129);
        $code129 = $this->requestAuthorizationCode($user, $this->s256Challenge($overlong129));

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $code129,
            'code_verifier' => $overlong129,
        ])->assertStatus(400);

        // 1e) Caracteres inválidos fora de [A-Za-z0-9\-._~] (RFC 7636 §4.1)
        $invalidCharsVerifier = str_repeat('A', 40).' !@#$%^&*()';
        $codeInvalidChars = $this->requestAuthorizationCode($user, $this->s256Challenge($invalidCharsVerifier));

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $codeInvalidChars,
            'code_verifier' => $invalidCharsVerifier,
        ])->assertStatus(400);

        // 1f) Adulteração de 1 único caractere em um code_verifier válido
        $verifierToTamper = Str::random(64);
        $tampered = substr($verifierToTamper, 0, -1).(str_ends_with($verifierToTamper, 'Z') ? 'A' : 'Z');
        $codeTampered = $this->requestAuthorizationCode($user, $this->s256Challenge($verifierToTamper));

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $codeTampered,
            'code_verifier' => $tampered,
        ])->assertStatus(400);
    }

    public function test_oauth21_rejects_unregistered_and_mismatched_redirect_uris(): void
    {
        $user = User::factory()->create();
        $verifier = Str::random(64);
        $challenge = $this->s256Challenge($verifier);

        $maliciousRedirectUris = [
            'https://evil.example/auth/callback',
            'http://localhost:3000.evil.com/auth/callback',
            'http://localhost:3000/auth/callback/extra',
            'http://localhost:3000/auth/callback?injected=1',
            'https://localhost:3000/auth/callback',
            'javascript:alert(1)',
        ];

        foreach ($maliciousRedirectUris as $badUri) {
            $response = $this->actingAs($user, 'web')->get('/oauth/authorize?'.http_build_query([
                'client_id' => $this->publicClient->id,
                'redirect_uri' => $badUri,
                'response_type' => 'code',
                'scope' => 'openid',
                'state' => 'state-'.Str::random(16),
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
            ]));

            $this->assertNotSame(
                302,
                $response->getStatusCode(),
                "O endpoint /oauth/authorize não deve redirecionar para redirect_uri não registrado: {$badUri}"
            );
            $this->assertGreaterThanOrEqual(400, $response->getStatusCode());
        }

        // Emite code legítimo para REGISTERED_REDIRECT_URI e tenta trocar com redirect_uri divergente
        $code1 = $this->requestAuthorizationCode($user, $challenge, redirectUri: self::REGISTERED_REDIRECT_URI);
        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'https://evil.example/auth/callback',
            'code' => $code1,
            'code_verifier' => $verifier,
        ])->assertStatus(400);

        // Mesmo outro redirect_uri registrado do mesmo client não pode trocar o code emitido para o primeiro URI
        $code2 = $this->requestAuthorizationCode($user, $challenge, redirectUri: self::REGISTERED_REDIRECT_URI);
        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::SECOND_REGISTERED_REDIRECT_URI,
            'code' => $code2,
            'code_verifier' => $verifier,
        ])->assertStatus(400);
    }

    public function test_oauth21_rejects_reused_authorization_code(): void
    {
        $user = User::factory()->create();
        $verifier = Str::random(64);
        $code = $this->requestAuthorizationCode($user, $this->s256Challenge($verifier));

        // 1ª troca legítima -> 200 OK
        $firstExchange = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ])->assertOk();

        $this->assertNotEmpty($firstExchange->json('access_token'));
        $this->assertSame(1, UserSession::query()->where('user_id', $user->id)->count());

        // 2ª tentativa (replay do mesmo authorization_code) -> MUST falhar com 400 invalid_grant
        $replay = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => self::REGISTERED_REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ]);

        $replay->assertStatus(400)
            ->assertJsonPath('error', 'invalid_grant');

        // Não deve criar segunda sessão
        $this->assertSame(1, UserSession::query()->where('user_id', $user->id)->count());
    }

    public function test_oauth21_blocks_disallowed_grants_and_response_types(): void
    {
        $user = User::factory()->create();

        foreach (['implicit', 'password', 'urn:ietf:params:oauth:grant-type:device_code', ''] as $grantType) {
            $this->postJson('/oauth/token', [
                'grant_type' => $grantType,
                'client_id' => $this->publicClient->id,
                'username' => $user->email,
                'password' => 'password',
            ])
                ->assertStatus(400)
                ->assertJsonPath('error', 'unsupported_grant_type');
        }

        $challenge = $this->s256Challenge(Str::random(64));

        foreach (['token', 'id_token', 'code token', 'code id_token'] as $responseType) {
            $this->actingAs($user, 'web')
                ->get('/oauth/authorize?'.http_build_query([
                    'client_id' => $this->publicClient->id,
                    'redirect_uri' => self::REGISTERED_REDIRECT_URI,
                    'response_type' => $responseType,
                    'state' => 'state-'.Str::random(16),
                    'code_challenge' => $challenge,
                    'code_challenge_method' => 'S256',
                ]))
                ->assertStatus(400)
                ->assertJsonPath('error', 'unsupported_response_type');
        }

        // code_challenge < 43 chars bloqueado na entrada de /oauth/authorize
        $this->actingAs($user, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $this->publicClient->id,
                'redirect_uri' => self::REGISTERED_REDIRECT_URI,
                'response_type' => 'code',
                'state' => 'state-'.Str::random(16),
                'code_challenge' => str_repeat('x', 42),
                'code_challenge_method' => 'S256',
            ]))
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_request');
    }

    // =========================================================================
    // 2. Refresh Token Reuse Detection (RFC 9700 / OAuth 2.1)
    // =========================================================================

    public function test_refresh_token_reuse_revokes_entire_family_with_401_while_isolating_other_devices(): void
    {
        $user = User::factory()->create();

        // Dispositivo A (Família 1) e Dispositivo B (Família 2)
        $deviceA = $this->performPkceLogin($user, userAgent: 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0');
        $deviceB = $this->performPkceLogin($user, userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Firefox/133.0');

        $sessionA = UserSession::query()
            ->where('user_id', $user->id)
            ->where('device_name', 'Chrome em Linux')
            ->firstOrFail();

        $sessionB = UserSession::query()
            ->where('user_id', $user->id)
            ->where('device_name', 'Firefox em macOS')
            ->firstOrFail();

        $familyA = $sessionA->family_id;

        // Rotação legítima 1 no Dispositivo A: RT1 -> (AT2, RT2)
        $rot1 = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $deviceA['refresh_token'],
        ])->assertOk();

        $at2 = (string) $rot1->json('access_token');
        $rt2 = (string) $rot1->json('refresh_token');

        // Rotação legítima 2 no Dispositivo A: RT2 -> (AT3, RT3)
        $rot2 = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $rt2,
        ])->assertOk();

        $at3 = (string) $rot2->json('access_token');
        $rt3 = (string) $rot2->json('refresh_token');

        // Confirma que AT3 legítimo está funcional antes do ataque
        Auth::forgetGuards();
        $this->withToken($at3)->getJson('/api/v1/tickets')->assertOk();

        // SIMULAÇÃO DE ROUBO: atacante reapresenta RT1 antigo (já rotacionado)
        $attackResponse = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $deviceA['refresh_token'],
        ]);

        $attackResponse
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_grant');

        $this->assertStringContainsString('no-store', strtolower((string) $attackResponse->headers->get('Cache-Control')));

        // 1) Sessão da Família A marcada como revogada
        $sessionA->refresh();
        $this->assertNotNull($sessionA->revoked_at);

        // 2) TODOS os refresh tokens da Família A revogados no banco
        $activeRefreshCountA = DB::table('oauth_refresh_tokens')
            ->where('family_id', $familyA)
            ->where('revoked', false)
            ->count();
        $this->assertSame(0, $activeRefreshCountA);

        // 3) TODOS os access tokens da Família A revogados no banco
        $familyAAccessTokenIds = DB::table('oauth_refresh_tokens')
            ->where('family_id', $familyA)
            ->pluck('access_token_id')
            ->all();
        $activeAccessCountA = DB::table('oauth_access_tokens')
            ->whereIn('id', $familyAAccessTokenIds)
            ->where('revoked', false)
            ->count();
        $this->assertSame(0, $activeAccessCountA);

        // 4) O novo refresh token legítimo RT3 também retorna 401 imediatamente
        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $rt3,
        ])
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_grant');

        // 5) O novo access token legítimo AT3 também falha com 401 na API e no /userinfo
        Auth::forgetGuards();
        $this->withToken($at3)->getJson('/api/v1/tickets')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($at3)->getJson('/api/v1/sessions')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($at3)->getJson('/userinfo')->assertUnauthorized();

        // 6) Isolamento: Dispositivo B (outra família do mesmo usuário) permanece intacto
        $sessionB->refresh();
        $this->assertNull($sessionB->revoked_at);

        Auth::forgetGuards();
        $this->withToken($deviceB['access_token'])->getJson('/userinfo')->assertOk();

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $deviceB['refresh_token'],
        ])->assertOk();
    }

    public function test_refresh_token_reuse_of_intermediate_token_with_wrong_client_still_revokes_family(): void
    {
        $user = User::factory()->create();
        $pair1 = $this->performPkceLogin($user);

        $rot1 = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $pair1['refresh_token'],
        ])->assertOk();

        $rt2 = (string) $rot1->json('refresh_token');

        $rot2 = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $rt2,
        ])->assertOk();

        $at3 = (string) $rot2->json('access_token');
        $rt3 = (string) $rot2->json('refresh_token');

        // Atacante tenta reutilizar RT2 intermediário mesmo com client_id forjado
        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => '00000000-0000-0000-0000-000000000000',
            'refresh_token' => $rt2,
        ])
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_grant');

        // Família inteira (AT3 e RT3) foi revogada
        Auth::forgetGuards();
        $this->withToken($at3)->getJson('/userinfo')->assertUnauthorized();

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $rt3,
        ])->assertStatus(401);

        // Refresh token corrompido/adulterado não gera 500
        $corrupted = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => 'not-a-valid-encrypted-refresh-token',
        ]);
        $this->assertContains($corrupted->getStatusCode(), [400, 401]);
    }

    // =========================================================================
    // 3. IDOR / Autorização (Policies)
    // =========================================================================

    public function test_idor_user_cannot_view_edit_comment_or_delete_another_users_ticket(): void
    {
        $victim = User::factory()->create(['role' => UserRole::User]);
        $attacker = User::factory()->create(['role' => UserRole::User]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $victimTokens = $this->performPkceLogin($victim);
        $attackerTokens = $this->performPkceLogin($attacker);
        $agentTokens = $this->performPkceLogin($agent);

        // Vítima cria chamado
        Auth::forgetGuards();
        $created = $this->withToken($victimTokens['access_token'])
            ->postJson('/api/v1/tickets', [
                'title' => 'Acesso confidencial ao cofre financeiro',
                'description' => 'Preciso de revisão de permissões no módulo financeiro corporativo.',
                'priority' => 'high',
                'category' => 'access',
            ])
            ->assertCreated();

        $ticketId = (int) $created->json('data.id');
        $ticketCode = (string) $created->json('data.code');

        // Agente adiciona nota interna sigilosa e comentário público
        Auth::forgetGuards();
        $this->withToken($agentTokens['access_token'])
            ->postJson("/api/v1/tickets/{$ticketId}/comments", [
                'body' => 'Nota interna: usuário sob auditoria de compliance.',
                'is_internal' => true,
            ])
            ->assertCreated();

        // Atacante tenta enumerar via listagem e busca por título/código
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->getJson('/api/v1/tickets')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->getJson('/api/v1/tickets?search='.urlencode($ticketCode))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Atacante tenta visualizar chamado de outro usuário (IDOR)
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->getJson("/api/v1/tickets/{$ticketId}")
            ->assertForbidden();

        // Atacante tenta editar chamado de outro usuário via PATCH e PUT (IDOR)
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->patchJson("/api/v1/tickets/{$ticketId}", [
                'title' => 'Chamado sequestrado pelo atacante',
                'status' => TicketStatus::Closed->value,
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->putJson("/api/v1/tickets/{$ticketId}", [
                'title' => 'Chamado sobrescrito via PUT',
            ])
            ->assertForbidden();

        // Atacante tenta comentar no chamado de outro usuário (IDOR)
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->postJson("/api/v1/tickets/{$ticketId}/comments", [
                'body' => 'Comentário injetado por usuário não autorizado.',
            ])
            ->assertForbidden();

        // Atacante tenta excluir chamado de outro usuário (IDOR)
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->deleteJson("/api/v1/tickets/{$ticketId}")
            ->assertForbidden();

        // Confirma integridade no banco de dados
        $ticket = Ticket::query()->findOrFail($ticketId);
        $this->assertSame('Acesso confidencial ao cofre financeiro', $ticket->title);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->deleted_at);
        $this->assertSame(1, $ticket->comments()->count());

        // Escalação de privilégio / Mass assignment no PRÓPRIO chamado da vítima
        Auth::forgetGuards();
        $this->withToken($victimTokens['access_token'])
            ->patchJson("/api/v1/tickets/{$ticketId}", [
                'assignee_id' => $agent->id,
                'requester_id' => $attacker->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.assignee', null)
            ->assertJsonPath('data.requester.id', $victim->id);

        // Usuário comum não consegue forjar comentário interno no próprio chamado
        Auth::forgetGuards();
        $this->withToken($victimTokens['access_token'])
            ->postJson("/api/v1/tickets/{$ticketId}/comments", [
                'body' => 'Tentativa de criar nota interna como usuário comum.',
                'is_internal' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_internal', false);

        // Vítima não visualiza a nota interna do agente no detalhe
        Auth::forgetGuards();
        $this->withToken($victimTokens['access_token'])
            ->getJson("/api/v1/tickets/{$ticketId}")
            ->assertOk()
            ->assertJsonCount(1, 'data.comments')
            ->assertJsonPath('data.comments.0.is_internal', false);
    }

    public function test_idor_cannot_enumerate_or_revoke_another_users_session(): void
    {
        $victim = User::factory()->create(['role' => UserRole::User]);
        $attacker = User::factory()->create(['role' => UserRole::User]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $victimTokens = $this->performPkceLogin($victim, userAgent: 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0');
        $attackerTokens = $this->performPkceLogin($attacker, userAgent: 'Mozilla/5.0 (Windows NT 10.0) Edg/131.0');
        $adminTokens = $this->performPkceLogin($admin, userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Safari/605.1');

        $victimSession = UserSession::query()->where('user_id', $victim->id)->firstOrFail();

        // Atacante não vê sessão da vítima na listagem
        Auth::forgetGuards();
        $attackerSessions = $this->withToken($attackerTokens['access_token'])
            ->getJson('/api/v1/sessions')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertNotSame($victimSession->id, $attackerSessions->json('data.0.id'));

        // Atacante (user) tentando DELETE /api/v1/sessions/{victimSession} -> 403
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->deleteJson("/api/v1/sessions/{$victimSession->id}")
            ->assertForbidden();

        // Mesmo admin não pode revogar sessão alheia por este endpoint pessoal -> 403
        Auth::forgetGuards();
        $this->withToken($adminTokens['access_token'])
            ->deleteJson("/api/v1/sessions/{$victimSession->id}")
            ->assertForbidden();

        // revoke-others do atacante não afeta sessões da vítima
        Auth::forgetGuards();
        $this->withToken($attackerTokens['access_token'])
            ->postJson('/api/v1/sessions/revoke-others')
            ->assertOk()
            ->assertJsonPath('revoked_count', 0);

        // Sessão, access token e refresh token da vítima continuam 100% íntegros
        $victimSession->refresh();
        $this->assertNull($victimSession->revoked_at);

        Auth::forgetGuards();
        $this->withToken($victimTokens['access_token'])
            ->getJson('/api/v1/sessions')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $victimTokens['refresh_token'],
        ])->assertOk();
    }

    public function test_kb_policies_block_unauthorized_user_and_agent_mutations(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $userTokens = $this->performPkceLogin($user);
        $agentTokens = $this->performPkceLogin($agent);

        $published = KbArticle::query()->create([
            'title' => 'Política de Senhas Corporativas',
            'content' => 'Conteúdo público detalhado sobre política corporativa de senhas fortes.',
            'category' => 'security',
            'status' => KbArticleStatus::Published,
            'author_id' => $admin->id,
        ]);

        $draft = KbArticle::query()->create([
            'title' => 'Runbook Interno de Resposta a Incidentes',
            'content' => 'Procedimento confidencial interno ainda em rascunho para equipe SecOps.',
            'category' => 'security',
            'status' => KbArticleStatus::Draft,
            'author_id' => $admin->id,
        ]);

        $archived = KbArticle::query()->create([
            'title' => 'Arquitetura Legada Descontinuada',
            'content' => 'Documento arquivado não visível para usuários comuns do portal.',
            'category' => 'infrastructure',
            'status' => KbArticleStatus::Archived,
            'author_id' => $admin->id,
        ]);

        // Usuário comum não lista rascunhos/arquivados mesmo forçando ?status=draft
        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->getJson('/api/v1/kb/articles?status=draft')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $published->id);

        // Usuário comum não visualiza rascunho nem arquivado diretamente
        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->getJson("/api/v1/kb/articles/{$draft->id}")
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->getJson("/api/v1/kb/articles/{$archived->id}")
            ->assertForbidden();

        // Usuário comum não cria artigo
        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->postJson('/api/v1/kb/articles', [
                'title' => 'Artigo malicioso criado por user',
                'content' => 'Tentativa de criar conteúdo não autorizado na Base de Conhecimento.',
                'status' => KbArticleStatus::Published->value,
            ])
            ->assertForbidden();

        // Usuário comum não edita artigo publicado nem rascunho (PATCH e PUT)
        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->patchJson("/api/v1/kb/articles/{$published->id}", [
                'title' => 'Defacement na KB',
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->putJson("/api/v1/kb/articles/{$draft->id}", [
                'status' => KbArticleStatus::Published->value,
            ])
            ->assertForbidden();

        // Usuário comum e Agente não podem excluir artigos
        Auth::forgetGuards();
        $this->withToken($userTokens['access_token'])
            ->deleteJson("/api/v1/kb/articles/{$published->id}")
            ->assertForbidden();

        Auth::forgetGuards();
        $this->withToken($agentTokens['access_token'])
            ->deleteJson("/api/v1/kb/articles/{$published->id}")
            ->assertForbidden();

        // Integridade do banco
        $this->assertSame(3, KbArticle::query()->count());
        $this->assertSame('Política de Senhas Corporativas', $published->fresh()->title);
        $this->assertSame(KbArticleStatus::Draft, $draft->fresh()->status);
    }

    public function test_unauthenticated_requests_are_rejected_with_401(): void
    {
        $this->getJson('/api/v1/tickets')->assertUnauthorized();
        $this->postJson('/api/v1/tickets', ['title' => 'Anon', 'description' => 'Unauthenticated attempt'])->assertUnauthorized();
        $this->getJson('/api/v1/kb/articles')->assertUnauthorized();
        $this->getJson('/api/v1/sessions')->assertUnauthorized();
        $this->postJson('/api/v1/sessions/revoke-others')->assertUnauthorized();
        $this->getJson('/userinfo')->assertUnauthorized();
    }

    // =========================================================================
    // 4. OIDC / JWKS — kid, Reconstrução da Chave Pública e Assinatura RS256
    // =========================================================================

    public function test_oidc_jwks_kid_matches_id_token_and_rs256_signature_verifies_with_jwks_public_key(): void
    {
        $user = User::factory()->create([
            'name' => 'Carlos Auditor',
            'email' => 'carlos.auditor@omnidesk.local',
            'role' => UserRole::User,
        ]);

        // 1) Discovery -> JWKS
        $discovery = $this->getJson('/.well-known/openid-configuration')->assertOk();
        $jwksPath = (string) parse_url((string) $discovery->json('jwks_uri'), PHP_URL_PATH);
        $this->assertSame('/.well-known/jwks.json', $jwksPath);

        $jwksResponse = $this->getJson($jwksPath)->assertOk();
        $keys = $jwksResponse->json('keys');
        $this->assertIsArray($keys);
        $this->assertNotEmpty($keys);

        $jwk = $keys[0];
        $this->assertSame('RSA', $jwk['kty'] ?? null);
        $this->assertSame('sig', $jwk['use'] ?? null);
        $this->assertSame('RS256', $jwk['alg'] ?? null);
        $this->assertNotEmpty($jwk['kid'] ?? null);
        $this->assertNotEmpty($jwk['n'] ?? null);
        $this->assertNotEmpty($jwk['e'] ?? null);

        // JWKS nunca pode expor parâmetros privados RSA
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth'] as $privateField) {
            $this->assertArrayNotHasKey($privateField, $jwk, "JWKS não deve expor parâmetro privado '{$privateField}'.");
        }

        // Valida RFC 7638 JWK Thumbprint SHA-256 (chaves em ordem lexicográfica: e, kty, n)
        $canonicalThumbprintJson = json_encode([
            'e' => $jwk['e'],
            'kty' => 'RSA',
            'n' => $jwk['n'],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $expectedKid = $this->base64UrlEncode(hash('sha256', $canonicalThumbprintJson, true));
        $this->assertSame($expectedKid, $jwk['kid']);

        // 2) Emite id_token + access_token via fluxo OAuth 2.1 + OIDC completo
        $nonce = 'audit-nonce-'.Str::random(24);
        $tokens = $this->performPkceLogin($user, scope: 'openid profile email', nonce: $nonce);
        $idToken = $tokens['id_token'];
        $accessToken = $tokens['access_token'];

        $parts = explode('.', $idToken);
        $this->assertCount(3, $parts, 'id_token deve ser um JWS compacto de 3 partes.');
        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $header = json_decode($this->base64UrlDecode($encodedHeader), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('RS256', $header['alg'] ?? null);
        $this->assertSame($jwk['kid'], $header['kid'] ?? null, 'kid do header do id_token deve bater exatamente com o JWKS.');

        // 3) Reconstrói chave pública RSA PEM exclusivamente a partir de (n, e) do /.well-known/jwks.json
        $publicKeyPem = $this->jwkToPem($jwk['n'], $jwk['e']);
        $publicKeyResource = openssl_pkey_get_public($publicKeyPem);
        $this->assertNotFalse($publicKeyResource, 'Chave pública RSA reconstruída do JWKS deve ser válida.');

        // 4) Verificação criptográfica RS256 direta via OpenSSL usando a chave do JWKS
        $signingInput = "{$encodedHeader}.{$encodedPayload}";
        $rawSignature = $this->base64UrlDecode($encodedSignature);
        $this->assertSame(
            1,
            openssl_verify($signingInput, $rawSignature, $publicKeyResource, OPENSSL_ALGO_SHA256),
            'Assinatura RS256 do id_token deve ser verificável pela chave pública exposta no JWKS.'
        );

        // 5) Verificação via lcobucci/jwt com a chave derivada do JWKS + validação de claims OIDC
        $jwtConfig = Configuration::forAsymmetricSigner(
            new Sha256,
            InMemory::plainText($publicKeyPem), // dummy para verificação
            InMemory::plainText($publicKeyPem)
        );
        $parsedIdToken = $jwtConfig->parser()->parse($idToken);
        $this->assertTrue($jwtConfig->validator()->validate(
            $parsedIdToken,
            new SignedWith(new Sha256, InMemory::plainText($publicKeyPem)),
            new IssuedBy((string) $discovery->json('issuer')),
            new PermittedFor($this->publicClient->id),
        ));
        $this->assertSame((string) $user->id, $parsedIdToken->claims()->get('sub'));
        $this->assertSame($nonce, $parsedIdToken->claims()->get('nonce'));
        $this->assertSame('user', $parsedIdToken->claims()->get('role'));
        $this->assertSame('carlos.auditor@omnidesk.local', $parsedIdToken->claims()->get('email'));

        // Também confirma que a assinatura RS256 do access_token bate com a mesma chave pública do JWKS
        $atParts = explode('.', $accessToken);
        $this->assertCount(3, $atParts);
        $this->assertSame(
            1,
            openssl_verify("{$atParts[0]}.{$atParts[1]}", $this->base64UrlDecode($atParts[2]), $publicKeyResource, OPENSSL_ALGO_SHA256)
        );

        // 6) Testes adversariais de adulteração e forjamento de JWT
        // 6a) Adulteração de payload (escalar role user -> admin mantendo assinatura)
        $payloadArray = json_decode($this->base64UrlDecode($encodedPayload), true, 512, JSON_THROW_ON_ERROR);
        $payloadArray['role'] = 'admin';
        $tamperedPayload = $this->base64UrlEncode(json_encode($payloadArray, JSON_THROW_ON_ERROR));
        $this->assertSame(
            0,
            openssl_verify("{$encodedHeader}.{$tamperedPayload}", $rawSignature, $publicKeyResource, OPENSSL_ALGO_SHA256),
            'Payload adulterado deve falhar verificação RS256.'
        );

        // 6b) Ataque alg: none
        $noneHeader = $this->base64UrlEncode(json_encode(['alg' => 'none', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $algNoneToken = "{$noneHeader}.{$tamperedPayload}.";
        Auth::forgetGuards();
        $this->withToken($algNoneToken)->getJson('/api/v1/tickets')->assertUnauthorized();

        // 6c) Token forjado com chave RSA própria do atacante (mesmo forjando o kid legítimo do JWKS!)
        $rogueKey = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertNotFalse($rogueKey);
        openssl_pkey_export($rogueKey, $roguePrivatePem);

        $rogueConfig = Configuration::forAsymmetricSigner(
            new Sha256,
            InMemory::plainText($roguePrivatePem),
            InMemory::plainText($publicKeyPem)
        );
        $now = new DateTimeImmutable;
        $forgedToken = $rogueConfig->builder()
            ->withHeader('kid', $jwk['kid'])
            ->issuedBy((string) $discovery->json('issuer'))
            ->permittedFor($this->publicClient->id)
            ->relatedTo((string) $user->id)
            ->issuedAt($now)
            ->expiresAt($now->modify('+1 hour'))
            ->withClaim('role', 'admin')
            ->getToken($rogueConfig->signer(), $rogueConfig->signingKey());

        $this->assertFalse($rogueConfig->validator()->validate(
            $forgedToken,
            new SignedWith(new Sha256, InMemory::plainText($publicKeyPem))
        ));

        Auth::forgetGuards();
        $this->withToken($forgedToken->toString())->getJson('/api/v1/tickets')->assertUnauthorized();
    }

    // =========================================================================
    // 5. Achados Reais da Auditoria AppSec (Provas de Conceito Reproduzíveis)
    // =========================================================================

    public function test_audit_finding_oidc_end_session_blocks_open_redirect_prefix_bypass(): void
    {
        $user = User::factory()->create();

        // Bypass clássico de str_starts_with('http://localhost:3000.evil.com', 'http://localhost:3000')
        $evilRedirects = [
            'http://localhost:3000.evil.com/phishing',
            'http://localhost:3000@evil.com/phishing',
        ];

        foreach ($evilRedirects as $evilUrl) {
            $response = $this->actingAs($user, 'web')
                ->get('/oauth/logout?'.http_build_query([
                    'post_logout_redirect_uri' => $evilUrl,
                ]));

            $location = (string) $response->headers->get('Location', '');
            $this->assertNotSame(
                $evilUrl,
                $location,
                "VULNERABILIDADE (CWE-601 Open Redirect): /oauth/logout redirecionou para host externo {$evilUrl} por validação via str_starts_with()."
            );
        }
    }

    public function test_audit_finding_api_enforces_oauth_scopes_on_protected_endpoints(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);

        // Emite access token real apenas com scope "openid" (SEM tickets:write e SEM sessions:manage)
        $minimalTokens = $this->performPkceLogin($user, scope: 'openid');

        Auth::forgetGuards();
        $createTicketResponse = $this->withToken($minimalTokens['access_token'])
            ->postJson('/api/v1/tickets', [
                'title' => 'Chamado criado sem scope tickets:write',
                'description' => 'Este token possui apenas o escopo openid e não deveria poder gravar chamados.',
            ]);

        $this->assertSame(
            403,
            $createTicketResponse->getStatusCode(),
            'VULNERABILIDADE (CWE-863 Missing Scope Enforcement): Token com apenas scope=openid conseguiu criar chamado sem tickets:write (status '.$createTicketResponse->getStatusCode().').'
        );
    }

    public function test_audit_finding_ticket_comments_count_does_not_leak_internal_notes_to_users(): void
    {
        $user = User::factory()->create(['role' => UserRole::User]);
        $agent = User::factory()->create(['role' => UserRole::Agent]);

        $userTokens = $this->performPkceLogin($user);
        $agentTokens = $this->performPkceLogin($agent);

        Auth::forgetGuards();
        $ticketId = (int) $this->withToken($userTokens['access_token'])
            ->postJson('/api/v1/tickets', [
                'title' => 'Erro de login no ERP interno',
                'description' => 'Ao acessar o ERP aparece mensagem de sessão inválida.',
            ])
            ->assertCreated()
            ->json('data.id');

        // Agente adiciona apenas 1 nota interna (0 comentários públicos)
        Auth::forgetGuards();
        $this->withToken($agentTokens['access_token'])
            ->postJson("/api/v1/tickets/{$ticketId}/comments", [
                'body' => 'Nota interna restrita ao time de suporte.',
                'is_internal' => true,
            ])
            ->assertCreated();

        // Usuário comum vê 0 comentários públicos, logo comments_count também deve ser 0
        Auth::forgetGuards();
        $detail = $this->withToken($userTokens['access_token'])
            ->getJson("/api/v1/tickets/{$ticketId}")
            ->assertOk()
            ->assertJsonCount(0, 'data.comments');

        $this->assertSame(
            0,
            $detail->json('data.comments_count'),
            'VULNERABILIDADE (CWE-200 Info Disclosure): comments_count vazou a quantidade de notas internas para usuário comum.'
        );
    }

    public function test_audit_finding_userinfo_does_not_leak_profile_or_email_without_scopes(): void
    {
        $user = User::factory()->create([
            'name' => 'Usuário Restrito',
            'email' => 'restrito@omnidesk.local',
        ]);

        // Emite token apenas com scope "openid" (sem "profile" e sem "email")
        $minimalTokens = $this->performPkceLogin($user, scope: 'openid');

        Auth::forgetGuards();
        $userinfo = $this->withToken($minimalTokens['access_token'])
            ->getJson('/userinfo')
            ->assertOk()
            ->assertJsonPath('sub', (string) $user->id);

        $this->assertArrayNotHasKey(
            'email',
            $userinfo->json(),
            'VULNERABILIDADE (OIDC Core §5.4): /userinfo retornou claim email mesmo sem o escopo email concedido.'
        );
        $this->assertArrayNotHasKey(
            'name',
            $userinfo->json(),
            'VULNERABILIDADE (OIDC Core §5.4): /userinfo retornou claim name mesmo sem o escopo profile concedido.'
        );
    }
}
