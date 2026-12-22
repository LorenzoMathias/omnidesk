<?php

namespace Database\Seeders;

use App\Models\PassportClient;
use Illuminate\Database\Seeder;

class SsoClientSeeder extends Seeder
{
    public function run(): void
    {
        $clientId = (string) config('passport.web_client_id', '01950000-0000-7000-8000-000000000001');
        $redirectUri = (string) config('passport.web_client_redirect_uri', 'http://localhost:3000/auth/callback');

        $client = PassportClient::query()->find($clientId);

        if ($client === null) {
            $client = new PassportClient;
            $client->id = $clientId;
        }

        // Cliente público First-Party (sem secret) — exige PKCE S256 no OAuth 2.1
        $client->forceFill([
            'owner_id' => null,
            'owner_type' => null,
            'name' => 'OmniDesk Web Portal (Nuxt 3)',
            'secret' => null,
            'provider' => 'users',
            'redirect_uris' => [$redirectUri],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
        ])->save();
    }
}
