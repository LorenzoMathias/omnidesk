<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\PassportClient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SsoOAuth21PkceTest extends TestCase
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

    public function test_openid_discovery_and_jwks_endpoints_return_valid_metadata(): void
    {
        $discovery = $this->getJson('/.well-known/openid-configuration');
        $discovery
            ->assertOk()
            ->assertJsonPath('code_challenge_methods_supported', ['S256'])
            ->assertJsonPath('id_token_signing_alg_values_supported', ['RS256'])
            ->assertJsonPath('response_types_supported', ['code'])
            ->assertJsonPath('grant_types_supported', ['authorization_code', 'refresh_token'])
            ->assertJsonStructure([
                'issuer',
                'authorization_endpoint',
                'token_endpoint',
                'userinfo_endpoint',
                'jwks_uri',
                'end_session_endpoint',
                'scopes_supported',
                'claims_supported',
            ]);

        $jwks = $this->getJson('/.well-known/jwks.json');
        $jwks
            ->assertOk()
            ->assertJsonPath('keys.0.kty', 'RSA')
            ->assertJsonPath('keys.0.use', 'sig')
            ->assertJsonPath('keys.0.alg', 'RS256')
            ->assertJsonStructure(['keys' => [['kty', 'use', 'alg', 'kid', 'n', 'e']]]);
    }

    public function test_oauth21_rejects_missing_pkce_plain_method_missing_state_and_implicit_flow(): void
    {
        $user = User::factory()->create();

        // Sem code_challenge
        $this->actingAs($user, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $this->publicClient->id,
                'redirect_uri' => 'http://localhost:3000/auth/callback',
                'response_type' => 'code',
                'state' => 'state-123',
            ]))
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_request');

        // Método plain proibido no OAuth 2.1
        $this->actingAs($user, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $this->publicClient->id,
                'redirect_uri' => 'http://localhost:3000/auth/callback',
                'response_type' => 'code',
                'code_challenge' => Str::random(64),
                'code_challenge_method' => 'plain',
                'state' => 'state-123',
            ]))
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_request');

        // Sem state
        $this->actingAs($user, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $this->publicClient->id,
                'redirect_uri' => 'http://localhost:3000/auth/callback',
                'response_type' => 'code',
                'code_challenge' => Str::random(64),
                'code_challenge_method' => 'S256',
            ]))
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_request');

        // Implicit flow bloqueado
        $this->actingAs($user, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $this->publicClient->id,
                'redirect_uri' => 'http://localhost:3000/auth/callback',
                'response_type' => 'token',
                'state' => 'state-123',
            ]))
            ->assertStatus(400)
            ->assertJsonPath('error', 'unsupported_response_type');

        // Password grant bloqueado no /oauth/token
        $this->postJson('/oauth/token', [
            'grant_type' => 'password',
            'client_id' => $this->publicClient->id,
            'username' => $user->email,
            'password' => 'password',
        ])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');
    }

    public function test_full_oauth21_pkce_flow_issues_jwt_id_token_and_validates_userinfo(): void
    {
        $user = User::factory()->create([
            'name' => 'Ana Silva',
            'email' => 'ana@omnidesk.local',
            'role' => UserRole::Admin,
        ]);

        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $state = 'csrf-state-'.Str::random(16);
        $nonce = 'oidc-nonce-'.Str::random(16);

        $authorizeResponse = $this->actingAs($user, 'web')->get('/oauth/authorize?'.http_build_query([
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'response_type' => 'code',
            'scope' => 'openid profile email tickets:read sessions:manage',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]));

        $authorizeResponse->assertRedirect();
        $location = (string) $authorizeResponse->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame($state, $query['state'] ?? null);
        $this->assertNotEmpty($query['code'] ?? null);

        // Code verifier incorreto deve falhar
        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'code' => $query['code'],
            'code_verifier' => Str::random(64),
        ])->assertStatus(400);

        // Refaz autorização para obter novo code válido e trocar com code_verifier correto
        $authorizeResponse2 = $this->actingAs($user, 'web')->get('/oauth/authorize?'.http_build_query([
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'response_type' => 'code',
            'scope' => 'openid profile email tickets:read sessions:manage',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]));
        parse_str((string) parse_url((string) $authorizeResponse2->headers->get('Location'), PHP_URL_QUERY), $query2);

        $tokenResponse = $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0.0.0 Safari/537.36',
        ])->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $this->publicClient->id,
            'redirect_uri' => 'http://localhost:3000/auth/callback',
            'code' => $query2['code'],
            'code_verifier' => $codeVerifier,
        ]);

        $tokenResponse
            ->assertOk()
            ->assertJsonStructure(['token_type', 'expires_in', 'access_token', 'refresh_token', 'id_token']);

        // Valida assinatura criptográfica RS256 e claims do ID Token
        $idTokenString = (string) $tokenResponse->json('id_token');
        $jwtConfig = Configuration::forAsymmetricSigner(
            new Sha256,
            InMemory::file(Passport::keyPath('oauth-private.key')),
            InMemory::file(Passport::keyPath('oauth-public.key'))
        );

        $parsedIdToken = $jwtConfig->parser()->parse($idTokenString);
        $this->assertTrue($jwtConfig->validator()->validate(
            $parsedIdToken,
            new SignedWith($jwtConfig->signer(), $jwtConfig->verificationKey()),
            new IssuedBy(rtrim((string) config('app.url'), '/')),
            new PermittedFor($this->publicClient->id),
        ));

        $jwksKid = $this->getJson('/.well-known/jwks.json')->json('keys.0.kid');
        $this->assertSame($jwksKid, $parsedIdToken->headers()->get('kid'));
        $this->assertSame((string) $user->id, $parsedIdToken->claims()->get('sub'));
        $this->assertSame($nonce, $parsedIdToken->claims()->get('nonce'));
        $this->assertSame('ana@omnidesk.local', $parsedIdToken->claims()->get('email'));
        $this->assertSame('admin', $parsedIdToken->claims()->get('role'));

        // Valida /userinfo com o Access Token JWT emitido
        $accessToken = (string) $tokenResponse->json('access_token');
        $this->withToken($accessToken)
            ->getJson('/userinfo')
            ->assertOk()
            ->assertJsonPath('sub', (string) $user->id)
            ->assertJsonPath('name', 'Ana Silva')
            ->assertJsonPath('email', 'ana@omnidesk.local')
            ->assertJsonPath('role', 'admin');
    }
}
