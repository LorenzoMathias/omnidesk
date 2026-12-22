<?php

namespace App\Http\Controllers\Auth;

use App\OAuth\SessionTokenManager;
use Illuminate\Http\Request;
use Laravel\Passport\Http\Controllers\ConvertsPsrResponses;
use Laravel\Passport\Http\Controllers\HandlesOAuthErrors;
use League\OAuth2\Server\AuthorizationServer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

class OAuthTokenController
{
    use ConvertsPsrResponses, HandlesOAuthErrors;

    public function __construct(
        protected AuthorizationServer $server,
        protected SessionTokenManager $sessionManager,
    ) {}

    /**
     * Emite e rotaciona tokens OAuth 2.1 (Authorization Code + PKCE e Refresh Token Rotation)
     * com detecção de reuso por família e rastreamento de sessões por dispositivo.
     */
    public function issueToken(
        ServerRequestInterface $psrRequest,
        ResponseInterface $psrResponse,
        Request $request
    ): Response {
        $grantType = (string) $request->input('grant_type', '');
        $incomingRefreshPayload = null;

        // OAuth 2.1: apenas grants seguros são permitidos neste endpoint
        if (! in_array($grantType, ['authorization_code', 'refresh_token', 'client_credentials'], true)) {
            return response()->json([
                'error' => 'unsupported_grant_type',
                'error_description' => 'Este servidor OAuth 2.1 aceita apenas authorization_code (PKCE) e refresh_token.',
            ], 400);
        }

        if ($grantType === 'refresh_token') {
            $encryptedRefreshToken = (string) $request->input('refresh_token', '');

            if ($encryptedRefreshToken !== '') {
                $inspection = $this->sessionManager->inspectIncomingRefreshToken($encryptedRefreshToken);
                $incomingRefreshPayload = $inspection['payload'];

                if ($inspection['status'] === 'reuse_detected') {
                    return response()->json([
                        'error' => 'invalid_grant',
                        'error_description' => 'Refresh token reuse detected. The entire session family has been revoked.',
                    ], 401)->withHeaders([
                        'Cache-Control' => 'no-store',
                        'Pragma' => 'no-cache',
                    ]);
                }

                if ($inspection['status'] === 'session_revoked') {
                    return response()->json([
                        'error' => 'invalid_grant',
                        'error_description' => 'The session associated with this refresh token has been revoked.',
                    ], 401)->withHeaders([
                        'Cache-Control' => 'no-store',
                        'Pragma' => 'no-cache',
                    ]);
                }
            }
        }

        $response = $this->withErrorHandling(fn () => $this->convertResponse(
            $this->server->respondToAccessTokenRequest($psrRequest, $psrResponse)
        ));

        if ($response->getStatusCode() !== 200) {
            return $response;
        }

        $body = json_decode((string) $response->getContent(), true);

        if (! is_array($body) || empty($body['refresh_token'])) {
            return $response;
        }

        $issuedRefreshPayload = $this->sessionManager->decryptRefreshTokenPayload((string) $body['refresh_token']);

        if ($issuedRefreshPayload === null) {
            return $response;
        }

        $newAccessTokenId = (string) ($issuedRefreshPayload['access_token_id'] ?? '');
        $newRefreshTokenId = (string) ($issuedRefreshPayload['refresh_token_id'] ?? '');
        $userId = $issuedRefreshPayload['user_id'] ?? null;
        $clientId = (string) ($issuedRefreshPayload['client_id'] ?? '');

        if ($newAccessTokenId === '' || $userId === null || $clientId === '') {
            return $response;
        }

        if ($grantType === 'authorization_code') {
            $this->sessionManager->registerAuthorizationCodeSession(
                userId: $userId,
                clientId: $clientId,
                accessTokenId: $newAccessTokenId,
                refreshTokenId: $newRefreshTokenId !== '' ? $newRefreshTokenId : null,
                request: $request,
            );
        } elseif ($grantType === 'refresh_token' && $incomingRefreshPayload !== null) {
            $this->sessionManager->rotateSessionTokens(
                previousRefreshTokenId: (string) $incomingRefreshPayload['refresh_token_id'],
                previousAccessTokenId: (string) $incomingRefreshPayload['access_token_id'],
                userId: $userId,
                clientId: $clientId,
                newAccessTokenId: $newAccessTokenId,
                newRefreshTokenId: $newRefreshTokenId !== '' ? $newRefreshTokenId : null,
                request: $request,
            );
        }

        return $response;
    }
}
