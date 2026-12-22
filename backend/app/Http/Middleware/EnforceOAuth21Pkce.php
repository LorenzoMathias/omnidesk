<?php

namespace App\Http\Middleware;

use App\OAuth\OidcBearerTokenResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnforceOAuth21Pkce
{
    /**
     * Impõe conformidade estrita com OAuth 2.1 no endpoint /oauth/authorize:
     * - Apenas response_type=code (bloqueia implicit flow).
     * - PKCE obrigatório com code_challenge_method=S256 (bloqueia plain).
     * - Parâmetro state obrigatório para proteção CSRF.
     * - Captura opcional do nonce OIDC para inclusão no id_token.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query('response_type') !== 'code') {
            return response()->json([
                'error' => 'unsupported_response_type',
                'error_description' => 'OAuth 2.1 exige response_type=code (fluxos legados estão desabilitados).',
            ], 400);
        }

        $codeChallenge = (string) $request->query('code_challenge', '');
        $codeChallengeMethod = (string) $request->query('code_challenge_method', '');
        $state = (string) $request->query('state', '');

        if (strlen($codeChallenge) < 43) {
            return response()->json([
                'error' => 'invalid_request',
                'error_description' => 'OAuth 2.1 exige code_challenge PKCE válido (mínimo 43 caracteres).',
            ], 400);
        }

        if ($codeChallengeMethod !== 'S256') {
            return response()->json([
                'error' => 'invalid_request',
                'error_description' => 'OAuth 2.1 exige code_challenge_method=S256 (método plain não é permitido).',
            ], 400);
        }

        if ($state === '') {
            return response()->json([
                'error' => 'invalid_request',
                'error_description' => 'O parâmetro state é obrigatório para proteção contra CSRF.',
            ], 400);
        }

        // Armazena o nonce OIDC quando o usuário já está autenticado no IdP
        $user = $request->user();
        $nonce = (string) $request->query('nonce', '');
        $clientId = (string) $request->query('client_id', '');

        if ($user !== null && $nonce !== '' && $clientId !== '') {
            Cache::put(
                OidcBearerTokenResponse::nonceCacheKey($clientId, (string) $user->getAuthIdentifier()),
                $nonce,
                now()->addMinutes(10)
            );
        }

        return $next($request);
    }
}
