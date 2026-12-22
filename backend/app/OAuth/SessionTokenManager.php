<?php

namespace App\OAuth;

use App\Models\User;
use App\Models\UserSession;
use Defuse\Crypto\Crypto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Throwable;

class SessionTokenManager
{
    /**
     * Resolve o identificador (jti) do Access Token atual no Passport v13 sem query extra.
     */
    public static function resolveAccessTokenId(?object $token): ?string
    {
        if ($token instanceof AccessToken) {
            $id = $token->oauth_access_token_id ?? $token->id ?? null;

            return is_string($id) && $id !== '' ? $id : null;
        }

        if ($token instanceof Token && ! empty($token->id)) {
            return (string) $token->id;
        }

        return null;
    }
    /**
     * Decodifica o payload criptografado do refresh token gerado pelo league/oauth2-server.
     *
     * @return array<string, mixed>|null
     */
    public function decryptRefreshTokenPayload(string $encryptedRefreshToken): ?array
    {
        try {
            $key = Passport::tokenEncryptionKey(app('encrypter'));
            $json = Crypto::decryptWithPassword($encryptedRefreshToken, $key);
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Inspeciona o refresh token recebido antes da emissão para detectar reuso (RFC 9700 / OAuth 2.1).
     * Se um refresh token já rotacionado/revogado for reapresentado, toda a família da sessão é revogada.
     *
     * @return array{status: 'ok'|'reuse_detected'|'session_revoked'|'invalid', payload: array<string, mixed>|null}
     */
    public function inspectIncomingRefreshToken(string $encryptedRefreshToken): array
    {
        $payload = $this->decryptRefreshTokenPayload($encryptedRefreshToken);

        if ($payload === null || empty($payload['refresh_token_id'])) {
            return ['status' => 'invalid', 'payload' => null];
        }

        $refreshTokenId = (string) $payload['refresh_token_id'];
        $record = DB::table('oauth_refresh_tokens')->where('id', $refreshTokenId)->first();

        if ($record === null) {
            return ['status' => 'invalid', 'payload' => $payload];
        }

        // Detecção de reuso: refresh token já utilizado/revogado foi reenviado!
        if ((bool) $record->revoked === true) {
            $this->revokeFamilyByRefreshTokenId($refreshTokenId);

            return ['status' => 'reuse_detected', 'payload' => $payload];
        }

        // Verifica se a sessão vinculada já foi encerrada (ex.: logout em outros dispositivos)
        $session = $this->findSessionByRefreshToken($refreshTokenId, $record->family_id ?? null);

        if ($session !== null && $session->isRevoked()) {
            $this->revokeSession($session);

            return ['status' => 'session_revoked', 'payload' => $payload];
        }

        return ['status' => 'ok', 'payload' => $payload];
    }

    /**
     * Cria uma nova sessão de dispositivo com nova família de tokens (grant_type=authorization_code).
     */
    public function registerAuthorizationCodeSession(
        int|string $userId,
        string $clientId,
        string $accessTokenId,
        ?string $refreshTokenId,
        Request $request
    ): UserSession {
        return DB::transaction(function () use ($userId, $clientId, $accessTokenId, $refreshTokenId, $request): UserSession {
            $familyId = (string) Str::uuid();
            $userAgent = $request->userAgent();

            $session = UserSession::query()->create([
                'user_id' => (int) $userId,
                'family_id' => $familyId,
                'client_id' => $clientId,
                'current_access_token_id' => $accessTokenId,
                'current_refresh_token_id' => $refreshTokenId,
                'device_name' => UserAgentParser::summarize($userAgent),
                'user_agent' => $userAgent,
                'ip_address' => $request->ip(),
                'last_active_at' => now(),
            ]);

            if ($refreshTokenId !== null) {
                DB::table('oauth_refresh_tokens')
                    ->where('id', $refreshTokenId)
                    ->update(['family_id' => $familyId]);
            }

            return $session;
        });
    }

    /**
     * Atualiza a sessão de dispositivo após a rotação do refresh token (grant_type=refresh_token),
     * garantindo a invalidação do par anterior e preservando o vínculo da família de tokens.
     */
    public function rotateSessionTokens(
        string $previousRefreshTokenId,
        string $previousAccessTokenId,
        int|string $userId,
        string $clientId,
        string $newAccessTokenId,
        ?string $newRefreshTokenId,
        Request $request
    ): UserSession {
        return DB::transaction(function () use (
            $previousRefreshTokenId,
            $previousAccessTokenId,
            $userId,
            $clientId,
            $newAccessTokenId,
            $newRefreshTokenId,
            $request
        ): UserSession {
            // Garante explicitamente a invalidação do par anterior
            DB::table('oauth_refresh_tokens')
                ->where('id', $previousRefreshTokenId)
                ->update(['revoked' => true]);

            DB::table('oauth_access_tokens')
                ->where('id', $previousAccessTokenId)
                ->update(['revoked' => true]);

            $previousRecord = DB::table('oauth_refresh_tokens')->where('id', $previousRefreshTokenId)->first();
            $session = $this->findSessionByRefreshToken($previousRefreshTokenId, $previousRecord->family_id ?? null);

            if ($session === null) {
                $familyId = $previousRecord->family_id ?? (string) Str::uuid();
                $userAgent = $request->userAgent();

                $session = UserSession::query()->create([
                    'user_id' => (int) $userId,
                    'family_id' => $familyId,
                    'client_id' => $clientId,
                    'current_access_token_id' => $newAccessTokenId,
                    'current_refresh_token_id' => $newRefreshTokenId,
                    'device_name' => UserAgentParser::summarize($userAgent),
                    'user_agent' => $userAgent,
                    'ip_address' => $request->ip(),
                    'last_active_at' => now(),
                ]);
            } else {
                $session->forceFill([
                    'current_access_token_id' => $newAccessTokenId,
                    'current_refresh_token_id' => $newRefreshTokenId,
                    'ip_address' => $request->ip() ?? $session->ip_address,
                    'last_active_at' => now(),
                ])->save();
            }

            if ($newRefreshTokenId !== null) {
                DB::table('oauth_refresh_tokens')
                    ->where('id', $newRefreshTokenId)
                    ->update(['family_id' => $session->family_id]);
            }

            return $session;
        });
    }

    /**
     * Revoga toda a família de tokens (sessão + access token atual + todos os refresh tokens da cadeia).
     */
    public function revokeFamilyByRefreshTokenId(string $refreshTokenId): void
    {
        DB::transaction(function () use ($refreshTokenId): void {
            $record = DB::table('oauth_refresh_tokens')->where('id', $refreshTokenId)->first();
            $familyId = $record->family_id ?? null;

            $session = $this->findSessionByRefreshToken($refreshTokenId, $familyId);

            if ($session !== null) {
                $this->revokeSession($session);

                return;
            }

            if ($familyId !== null) {
                $accessTokenIds = DB::table('oauth_refresh_tokens')
                    ->where('family_id', $familyId)
                    ->pluck('access_token_id')
                    ->all();

                DB::table('oauth_refresh_tokens')
                    ->where('family_id', $familyId)
                    ->update(['revoked' => true]);

                if ($accessTokenIds !== []) {
                    DB::table('oauth_access_tokens')
                        ->whereIn('id', $accessTokenIds)
                        ->update(['revoked' => true]);
                }
            } elseif ($record !== null) {
                DB::table('oauth_refresh_tokens')->where('id', $refreshTokenId)->update(['revoked' => true]);
                DB::table('oauth_access_tokens')->where('id', $record->access_token_id)->update(['revoked' => true]);
            }
        });
    }

    /**
     * Revoga uma sessão específica e todos os tokens (access + refresh) associados à sua família.
     */
    public function revokeSession(UserSession $session): void
    {
        DB::transaction(function () use ($session): void {
            $familyAccessTokenIds = DB::table('oauth_refresh_tokens')
                ->where('family_id', $session->family_id)
                ->pluck('access_token_id')
                ->all();

            $accessTokenIds = array_values(array_unique(array_filter([
                $session->current_access_token_id,
                ...$familyAccessTokenIds,
            ])));

            if ($accessTokenIds !== []) {
                DB::table('oauth_access_tokens')
                    ->whereIn('id', $accessTokenIds)
                    ->update(['revoked' => true]);
            }

            DB::table('oauth_refresh_tokens')
                ->where(function ($query) use ($session, $accessTokenIds): void {
                    $query->where('family_id', $session->family_id);

                    if ($session->current_refresh_token_id !== null) {
                        $query->orWhere('id', $session->current_refresh_token_id);
                    }

                    if ($accessTokenIds !== []) {
                        $query->orWhereIn('access_token_id', $accessTokenIds);
                    }
                })
                ->update(['revoked' => true]);

            if ($session->revoked_at === null) {
                $session->forceFill(['revoked_at' => now()])->save();
            }
        });
    }

    /**
     * Logout em outros dispositivos: revoga todas as sessões/tokens do usuário exceto a sessão atual.
     */
    public function revokeOtherSessions(User $user, string $currentAccessTokenId): int
    {
        return DB::transaction(function () use ($user, $currentAccessTokenId): int {
            $otherSessions = UserSession::query()
                ->where('user_id', $user->getKey())
                ->whereNull('revoked_at')
                ->where('current_access_token_id', '!=', $currentAccessTokenId)
                ->get();

            if ($otherSessions->isEmpty()) {
                // Também revoga quaisquer tokens órfãos do usuário que não sejam o atual
                $orphanTokenIds = DB::table('oauth_access_tokens')
                    ->where('user_id', $user->getKey())
                    ->where('id', '!=', $currentAccessTokenId)
                    ->where('revoked', false)
                    ->pluck('id')
                    ->all();

                if ($orphanTokenIds !== []) {
                    DB::table('oauth_access_tokens')->whereIn('id', $orphanTokenIds)->update(['revoked' => true]);
                    DB::table('oauth_refresh_tokens')->whereIn('access_token_id', $orphanTokenIds)->update(['revoked' => true]);
                }

                return 0;
            }

            $familyIds = $otherSessions->pluck('family_id')->filter()->values()->all();
            $sessionAccessTokenIds = $otherSessions->pluck('current_access_token_id')->filter()->values()->all();
            $sessionRefreshTokenIds = $otherSessions->pluck('current_refresh_token_id')->filter()->values()->all();

            $familyAccessTokenIds = DB::table('oauth_refresh_tokens')
                ->whereIn('family_id', $familyIds)
                ->pluck('access_token_id')
                ->all();

            $allOtherAccessTokenIds = array_values(array_diff(
                array_unique(array_merge($sessionAccessTokenIds, $familyAccessTokenIds)),
                [$currentAccessTokenId]
            ));

            if ($allOtherAccessTokenIds !== []) {
                DB::table('oauth_access_tokens')
                    ->whereIn('id', $allOtherAccessTokenIds)
                    ->update(['revoked' => true]);
            }

            // Revoga também quaisquer tokens ativos sem sessão registrada (exceto o atual)
            DB::table('oauth_access_tokens')
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $currentAccessTokenId)
                ->where('revoked', false)
                ->update(['revoked' => true]);

            DB::table('oauth_refresh_tokens')
                ->where(function ($query) use ($familyIds, $sessionRefreshTokenIds, $allOtherAccessTokenIds): void {
                    $query->whereIn('family_id', $familyIds);

                    if ($sessionRefreshTokenIds !== []) {
                        $query->orWhereIn('id', $sessionRefreshTokenIds);
                    }

                    if ($allOtherAccessTokenIds !== []) {
                        $query->orWhereIn('access_token_id', $allOtherAccessTokenIds);
                    }
                })
                ->update(['revoked' => true]);

            UserSession::query()
                ->whereIn('id', $otherSessions->pluck('id')->all())
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            return $otherSessions->count();
        });
    }

    /**
     * Revoga a sessão atual do usuário (logout no dispositivo atual).
     */
    public function revokeCurrentSession(User $user, string $currentAccessTokenId): void
    {
        $session = UserSession::query()
            ->where('user_id', $user->getKey())
            ->where('current_access_token_id', $currentAccessTokenId)
            ->first();

        if ($session !== null) {
            $this->revokeSession($session);

            return;
        }

        DB::transaction(function () use ($currentAccessTokenId): void {
            DB::table('oauth_access_tokens')
                ->where('id', $currentAccessTokenId)
                ->update(['revoked' => true]);

            DB::table('oauth_refresh_tokens')
                ->where('access_token_id', $currentAccessTokenId)
                ->update(['revoked' => true]);
        });
    }

    private function findSessionByRefreshToken(string $refreshTokenId, ?string $familyId): ?UserSession
    {
        if ($familyId !== null) {
            $byFamily = UserSession::query()->where('family_id', $familyId)->first();

            if ($byFamily !== null) {
                return $byFamily;
            }
        }

        return UserSession::query()
            ->where('current_refresh_token_id', $refreshTokenId)
            ->first();
    }
}
