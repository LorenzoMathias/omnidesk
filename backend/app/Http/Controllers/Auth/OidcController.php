<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\OAuth\JwksBuilder;
use App\OAuth\SessionTokenManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Passport;

class OidcController extends Controller
{
    public function __construct(
        private readonly JwksBuilder $jwksBuilder,
        private readonly SessionTokenManager $sessionManager,
    ) {}

    /**
     * Documento de descoberta OpenID Connect (RFC 8414 / OIDC Discovery 1.0).
     */
    public function openidConfiguration(): JsonResponse
    {
        $issuer = rtrim((string) config('app.url'), '/');

        return response()->json([
            'issuer' => $issuer,
            'authorization_endpoint' => "{$issuer}/oauth/authorize",
            'token_endpoint' => "{$issuer}/oauth/token",
            'userinfo_endpoint' => "{$issuer}/userinfo",
            'jwks_uri' => "{$issuer}/.well-known/jwks.json",
            'end_session_endpoint' => "{$issuer}/oauth/logout",
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => array_keys(Passport::$scopes),
            'claims_supported' => [
                'sub',
                'iss',
                'aud',
                'exp',
                'iat',
                'auth_time',
                'nonce',
                'name',
                'email',
                'email_verified',
                'role',
                'updated_at',
            ],
        ])->header('Cache-Control', 'public, max-age=300');
    }

    /**
     * Conjunto público de chaves JWKS (RS256) para verificação offline de Access e ID Tokens.
     */
    public function jwks(): JsonResponse
    {
        return response()
            ->json($this->jwksBuilder->toJwks())
            ->header('Cache-Control', 'public, max-age=300');
    }

    /**
     * Endpoint OIDC /userinfo protegido por JWT Bearer (guard api / Passport).
     */
    public function userinfo(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $claims = [
            'sub' => (string) $user->getKey(),
        ];

        $includeProfile = $user->tokenCan('profile');
        $includeEmail = $user->tokenCan('email');

        if ($includeProfile) {
            $claims['name'] = $user->name;
            $claims['role'] = $user->role?->value ?? 'user';
            $claims['updated_at'] = $user->updated_at?->getTimestamp();
        }

        if ($includeEmail) {
            $claims['email'] = $user->email;
            $claims['email_verified'] = $user->email_verified_at !== null;
        }

        return response()->json($claims);
    }

    /**
     * RP-Initiated Logout: encerra sessão web do IdP e, se houver Bearer token válido, revoga a sessão atual.
     */
    public function endSession(Request $request): RedirectResponse|JsonResponse
    {
        $apiUser = Auth::guard('api')->user();

        if ($apiUser instanceof User) {
            $tokenId = SessionTokenManager::resolveAccessTokenId($apiUser->token());
            if ($tokenId !== null) {
                $this->sessionManager->revokeCurrentSession($apiUser, $tokenId);
            }
        }

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $redirectUri = (string) $request->query('post_logout_redirect_uri', '');
        $allowedFrontendOrigin = (string) config('app.frontend_url', 'http://localhost:3000');

        if ($redirectUri !== '' && $this->isAllowedRedirectOrigin($redirectUri, $allowedFrontendOrigin)) {
            return redirect()->away($redirectUri);
        }

        return response()->json([
            'message' => 'Sessão SSO encerrada com sucesso.',
        ]);
    }

    /**
     * Valida estritamente scheme, host e porta contra a origem permitida (mitiga CWE-601 Open Redirect).
     * Rejeita userinfo (ex.: http://localhost:3000@evil.com) e subdomínios/prefixos forjados.
     */
    private function isAllowedRedirectOrigin(string $candidateUrl, string $allowedOrigin): bool
    {
        $candidate = parse_url($candidateUrl);
        $allowed = parse_url($allowedOrigin);

        if (! is_array($candidate) || ! is_array($allowed)) {
            return false;
        }

        // Bloqueia credenciais embutidas na URL (user@host)
        if (isset($candidate['user']) || isset($candidate['pass'])) {
            return false;
        }

        $candidateScheme = strtolower((string) ($candidate['scheme'] ?? ''));
        $allowedScheme = strtolower((string) ($allowed['scheme'] ?? ''));

        if (! in_array($candidateScheme, ['http', 'https'], true) || $candidateScheme !== $allowedScheme) {
            return false;
        }

        $candidateHost = strtolower((string) ($candidate['host'] ?? ''));
        $allowedHost = strtolower((string) ($allowed['host'] ?? ''));

        if ($candidateHost === '' || $candidateHost !== $allowedHost) {
            return false;
        }

        $candidatePort = $candidate['port'] ?? ($candidateScheme === 'https' ? 443 : 80);
        $allowedPort = $allowed['port'] ?? ($allowedScheme === 'https' ? 443 : 80);

        return (int) $candidatePort === (int) $allowedPort;
    }
}
