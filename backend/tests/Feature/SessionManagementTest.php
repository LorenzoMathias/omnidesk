<?php

namespace Tests\Feature;

use App\Models\PassportClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class SessionManagementTest extends TestCase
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
    private function loginDevice(User $user, string $userAgent): array
    {
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $authorize = $this->actingAs($user, 'web')->get('/oauth/authorize?'.http_build_query([
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'response_type' => 'code',
            'scope' => 'openid profile email sessions:manage',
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

    public function test_user_can_list_sessions_revoke_individual_and_logout_other_devices_keeping_current(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $deviceA = $this->loginDevice($user, 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0.0.0 Safari/537.36');
        $deviceB = $this->loginDevice($user, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) Firefox/133.0');
        $deviceC = $this->loginDevice($user, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1');
        $otherUserDevice = $this->loginDevice($otherUser, 'Mozilla/5.0 (Windows NT 10.0) Edg/131.0');

        // 1) Lista sessões a partir do Dispositivo A
        Auth::forgetGuards();
        $list = $this->withToken($deviceA['access_token'])
            ->getJson('/api/v1/sessions')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $sessions = collect($list->json('data'));
        $currentSessions = $sessions->where('is_current', true);
        $this->assertCount(1, $currentSessions);
        $this->assertSame('Chrome em Linux', $currentSessions->first()['device_name']);

        // 2) Outro usuário não pode revogar sessão do usuário 1
        $deviceCSessionId = $sessions->firstWhere('device_name', 'Safari em iOS')['id'];
        Auth::forgetGuards();
        $this->withToken($otherUserDevice['access_token'])
            ->deleteJson("/api/v1/sessions/{$deviceCSessionId}")
            ->assertForbidden();

        // 3) Revogação individual do Dispositivo C
        Auth::forgetGuards();
        $this->withToken($deviceA['access_token'])
            ->deleteJson("/api/v1/sessions/{$deviceCSessionId}")
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($deviceC['access_token'])->getJson('/userinfo')->assertUnauthorized();
        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $deviceC['refresh_token'],
        ])->assertStatus(401);

        // 4) Logout em outros dispositivos a partir do Dispositivo A (revoga B, mantém A)
        Auth::forgetGuards();
        $this->withToken($deviceA['access_token'])
            ->postJson('/api/v1/sessions/revoke-others')
            ->assertOk()
            ->assertJsonPath('revoked_count', 1);

        // Dispositivo B imediatamente revogado (access + refresh)
        Auth::forgetGuards();
        $this->withToken($deviceB['access_token'])->getJson('/userinfo')->assertUnauthorized();
        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $deviceB['refresh_token'],
        ])->assertStatus(401);

        // Dispositivo A continua 100% ativo (API + rotação de refresh token)
        Auth::forgetGuards();
        $this->withToken($deviceA['access_token'])
            ->getJson('/api/v1/sessions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.is_current', true);

        $rotatedA = $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $this->publicClient->id,
            'refresh_token' => $deviceA['refresh_token'],
        ])->assertOk();

        // 5) Logout do próprio Dispositivo A
        Auth::forgetGuards();
        $this->withToken((string) $rotatedA->json('access_token'))
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken((string) $rotatedA->json('access_token'))
            ->getJson('/userinfo')
            ->assertUnauthorized();
    }
}
