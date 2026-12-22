<?php

use App\Http\Controllers\Auth\OAuthTokenController;
use App\Http\Controllers\Auth\OidcController;
use App\Http\Controllers\Auth\SsoLoginController;
use App\Http\Middleware\EnforceOAuth21Pkce;
use Illuminate\Support\Facades\Route;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;

Route::get('/', function () {
    return response()->json([
        'name' => 'OmniDesk API & SSO Identity Provider',
        'openid_configuration' => url('/.well-known/openid-configuration'),
        'openapi_docs' => url('/docs/api'),
        'health' => url('/api/health'),
    ]);
});

// =============================================================================
// Identity Provider — Login Web do SSO
// =============================================================================
Route::middleware('web')->group(function (): void {
    Route::get('/login', [SsoLoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [SsoLoginController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.submit');
    Route::post('/logout', [SsoLoginController::class, 'logout'])->name('logout');
});

// =============================================================================
// OpenID Connect Discovery, JWKS, UserInfo e End Session
// =============================================================================
Route::get('/.well-known/openid-configuration', [OidcController::class, 'openidConfiguration'])
    ->withoutMiddleware(['web'])
    ->name('oidc.discovery');

Route::get('/.well-known/jwks.json', [OidcController::class, 'jwks'])
    ->withoutMiddleware(['web'])
    ->name('oidc.jwks');

Route::match(['get', 'post'], '/userinfo', [OidcController::class, 'userinfo'])
    ->withoutMiddleware(['web'])
    ->middleware('auth:api')
    ->name('oidc.userinfo');

Route::match(['get', 'post'], '/oauth/logout', [OidcController::class, 'endSession'])
    ->middleware('web')
    ->name('oidc.end_session');

// =============================================================================
// OAuth 2.1 (Authorization Code + PKCE S256 obrigatório + Refresh Token Rotation)
// =============================================================================
Route::prefix('oauth')->as('passport.')->group(function (): void {
    Route::post('/token', [OAuthTokenController::class, 'issueToken'])
        ->withoutMiddleware(['web'])
        ->middleware('throttle:60,1')
        ->name('token');

    Route::get('/authorize', [AuthorizationController::class, 'authorize'])
        ->middleware(['web', EnforceOAuth21Pkce::class])
        ->name('authorizations.authorize');

    Route::middleware(['web', 'auth'])->group(function (): void {
        Route::post('/authorize', [ApproveAuthorizationController::class, 'approve'])
            ->name('authorizations.approve');

        Route::delete('/authorize', [DenyAuthorizationController::class, 'deny'])
            ->name('authorizations.deny');
    });
});
