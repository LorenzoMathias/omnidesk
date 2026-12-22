<?php

namespace App\OAuth;

class UserAgentParser
{
    public static function summarize(?string $userAgent): string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return 'Dispositivo desconhecido';
        }

        $ua = $userAgent;

        if (stripos($ua, 'curl/') !== false) {
            return 'cURL CLI';
        }

        if (stripos($ua, 'PostmanRuntime') !== false) {
            return 'Postman';
        }

        $browser = match (true) {
            stripos($ua, 'Edg/') !== false => 'Microsoft Edge',
            stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false => 'Opera',
            stripos($ua, 'Firefox/') !== false => 'Firefox',
            stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false => 'Chrome',
            stripos($ua, 'Safari/') !== false && stripos($ua, 'Chrome/') === false => 'Safari',
            default => 'Navegador Web',
        };

        $os = match (true) {
            stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false => 'iOS',
            stripos($ua, 'Android') !== false => 'Android',
            stripos($ua, 'Windows') !== false => 'Windows',
            stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false => 'macOS',
            stripos($ua, 'Linux') !== false => 'Linux',
            default => 'OS desconhecido',
        };

        return "{$browser} em {$os}";
    }
}
