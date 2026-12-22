<?php

namespace Tests\Feature;

use App\Models\PassportClient;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class RefreshTokenRotationTest extends TestCase
{
    use RefreshDatabase;

    private PassportClient $publicClient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicClient = new PassportClient;
        $this->publicClient->id = '01950000-0000-7000-8000-000000000001';
        $this->publicClient->forceFill([
            'name' => 'OmniDesk Web Portal',
            'secret' => null,
            'provider' => 'users',
            'redirect_uris' => ['http://localhost:3000/auth/callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
        ])->save();
    }

    /**
     * @return array{access_token: string, refresh_token: string}
     */
    private function issuePkceTokenPair(User $user, string $userAgent = 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0'): array
    {
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $authorize = $this->actingAs($user, 'web')->get('/oauth/authorize?'.http_build_query([
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'response_type' => 'code',
            'scope' => 'openid profile email tickets:read sessions:manage',
            'state' => Str::random(24),
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]));

        parse_str((string) parse_url((string) $authorize->headers->get('Location'), PHP_URL_QUERY), $query);

        $tokenResponse = $this->withHeaders(['User-Agent' => $userAgent])->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'code' => $query['code'],
            'code_verifier' => $codeVerifier,
        ])->assertOk();

        return [
            'access_token' => (string) $tokenResponse->json('access_token'),
            'refresh_token' => (string) $tokenResponse->json('refresh_token'),
        ];
    }

    public function test_refresh_token_rotates_and_replaying_old_token_revokes_entire_family(): void
    {
        $user = User::factory()->create();

        // 1) Login inicial -> par (AT1, RT1)
        $pair1 = $this->issuePkceTokenPair($user);
        $session = UserSession::query()->where('user_id', $user->id)->firstOrFail();
        $originalFamilyId = $session->family_id;

        // 2) Primeira rotação: RT1 -> (AT2, RT2)
        $rotate1 = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $pair1['refresh_token'],
        ])->assertOk();

        $at2 = (string) $rotate1->json('access_token');
        $rt2 = (string) $rotate1->json('refresh_token');

        $this->assertNotSame($pair1['access_token'], $at2);
        $this->assertNotSame($pair1['refresh_token'], $rt2);

        // Limpa cache do guard para garantir verificação real contra o banco
        Auth::forgetGuards();

        // AT1 anterior deve estar imediatamente invalidado; AT2 funciona
        $this->withToken($pair1['access_token'])->getJson('/userinfo')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($at2)->getJson('/userinfo')->assertOk();

        // 3) Segunda rotação: RT2 -> (AT3, RT3) na mesma família
        $rotate2 = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $rt2,
        ])->assertOk();

        $at3 = (string) $rotate2->json('access_token');
        $rt3 = (string) $rotate2->json('refresh_token');

        $session->refresh();
        $this->assertSame($originalFamilyId, $session->family_id);
        $this->assertNull($session->revoked_at);

        // 4) Ataque de replay: reutilizar RT1 histórico deve revogar TODA a família (incluindo AT3 e RT3!)
        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $pair1['refresh_token'],
        ])
            ->assertStatus(401)
            ->assertJsonPath('error', 'invalid_grant');

        $session->refresh();
        $this->assertNotNull($session->revoked_at);

        Auth::forgetGuards();
        $this->withToken($at3)->getJson('/userinfo')->assertUnauthorized();

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $rt3,
        ])->assertStatus(401);
    }
}
