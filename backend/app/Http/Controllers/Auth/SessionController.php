<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserSessionResource;
use App\Models\User;
use App\Models\UserSession;
use App\OAuth\SessionTokenManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SessionController extends Controller
{
    public function __construct(
        private readonly SessionTokenManager $sessionManager,
    ) {}

    /**
     * Listar sessões ativas do usuário autenticado.
     *
     * Retorna todos os dispositivos com sessões ativas, destacando o dispositivo da requisição atual (`is_current`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $currentTokenId = $this->resolveCurrentAccessTokenId($user);

        $sessions = UserSession::query()
            ->where('user_id', $user->getKey())
            ->active()
            ->orderByDesc('last_active_at')
            ->get()
            ->each(function (UserSession $session) use ($currentTokenId): void {
                $session->setAttribute('is_current', $currentTokenId !== null && $session->current_access_token_id === $currentTokenId);
            });

        return UserSessionResource::collection($sessions);
    }

    /**
     * Encerrar uma sessão específica do usuário autenticado.
     */
    public function destroy(Request $request, UserSession $session): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($session->user_id !== $user->getKey()) {
            abort(403, 'Você não tem permissão para encerrar esta sessão.');
        }

        $this->sessionManager->revokeSession($session);

        return response()->json([
            'message' => 'Sessão encerrada com sucesso.',
            'revoked_session_id' => $session->id,
        ]);
    }

    /**
     * Logout em outros dispositivos.
     *
     * Revoga imediatamente todos os access tokens, refresh tokens e sessões ativas de outros dispositivos,
     * mantendo a sessão atual intacta.
     */
    public function revokeOthers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentTokenId = $this->resolveCurrentAccessTokenId($user);

        if ($currentTokenId === null) {
            abort(400, 'Não foi possível identificar o token da sessão atual.');
        }

        $revokedCount = $this->sessionManager->revokeOtherSessions($user, $currentTokenId);

        return response()->json([
            'message' => $revokedCount > 0
                ? "{$revokedCount} sessão(ões) em outros dispositivos foram encerradas."
                : 'Não havia outras sessões ativas em outros dispositivos.',
            'revoked_count' => $revokedCount,
        ]);
    }

    /**
     * Logout da sessão atual (revoga access token e refresh token do dispositivo atual).
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $currentTokenId = $this->resolveCurrentAccessTokenId($user);

        if ($currentTokenId !== null) {
            $this->sessionManager->revokeCurrentSession($user, $currentTokenId);
        }

        return response()->json([
            'message' => 'Logout realizado com sucesso.',
        ]);
    }

    private function resolveCurrentAccessTokenId(User $user): ?string
    {
        return SessionTokenManager::resolveAccessTokenId($user->token());
    }
}
