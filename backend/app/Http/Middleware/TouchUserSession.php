<?php

namespace App\Http\Middleware;

use App\Models\UserSession;
use App\OAuth\SessionTokenManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TouchUserSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        $tokenId = SessionTokenManager::resolveAccessTokenId($user?->token());

        if ($tokenId !== null) {
            // Atualiza last_active_at com throttle de 60s para evitar write amplification
            UserSession::query()
                ->where('current_access_token_id', $tokenId)
                ->whereNull('revoked_at')
                ->where(function ($query): void {
                    $query->whereNull('last_active_at')
                        ->orWhere('last_active_at', '<', now()->subSeconds(60));
                })
                ->update([
                    'last_active_at' => now(),
                    'ip_address' => $request->ip(),
                ]);
        }

        return $response;
    }
}
