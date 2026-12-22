<?php

return [
    'guard' => 'web',
    'middleware' => [],
    'private_key' => env('PASSPORT_PRIVATE_KEY'),
    'public_key' => env('PASSPORT_PUBLIC_KEY'),
    'connection' => env('PASSPORT_CONNECTION'),

    // Configurações OmniDesk SSO (OAuth 2.1 + OIDC)
    'access_token_ttl_minutes' => (int) env('PASSPORT_ACCESS_TOKEN_TTL_MINUTES', 15),
    'refresh_token_ttl_days' => (int) env('PASSPORT_REFRESH_TOKEN_TTL_DAYS', 14),
    'web_client_id' => env('SSO_WEB_CLIENT_ID', '01950000-0000-7000-8000-000000000001'),
    'web_client_redirect_uri' => env('SSO_WEB_CLIENT_REDIRECT_URI', 'http://localhost:3000/auth/callback'),
];
