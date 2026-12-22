<?php

namespace App\OAuth;

use Laravel\Passport\Passport;
use RuntimeException;

class JwksBuilder
{
    /**
     * Constrói o conjunto JWKS (RFC 7517) a partir da chave pública RSA do Passport.
     *
     * @return array{keys: array<int, array<string, string>>}
     */
    public function toJwks(): array
    {
        $publicKeyPem = $this->readPublicKeyPem();
        $resource = openssl_pkey_get_public($publicKeyPem);

        if ($resource === false) {
            throw new RuntimeException('Não foi possível carregar a chave pública RSA do Passport.');
        }

        $details = openssl_pkey_get_details($resource);

        if (! is_array($details) || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA || ! isset($details['rsa'])) {
            throw new RuntimeException('A chave pública configurada não é uma chave RSA válida.');
        }

        $n = $this->base64UrlEncode($details['rsa']['n']);
        $e = $this->base64UrlEncode($details['rsa']['e']);
        $kid = $this->computeThumbprint($n, $e);

        return [
            'keys' => [
                [
                    'kty' => 'RSA',
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'kid' => $kid,
                    'n' => $n,
                    'e' => $e,
                ],
            ],
        ];
    }

    /**
     * Retorna o Key ID (RFC 7638 JWK Thumbprint SHA-256) determinístico da chave RSA atual.
     */
    public function kid(): string
    {
        $jwks = $this->toJwks();

        return $jwks['keys'][0]['kid'];
    }

    public function readPublicKeyPem(): string
    {
        $configured = str_replace('\\n', "\n", (string) (config('passport.public_key') ?? ''));

        if ($configured !== '') {
            return $configured;
        }

        $path = Passport::keyPath('oauth-public.key');

        if (! is_file($path)) {
            throw new RuntimeException("Chave pública RSA não encontrada em {$path}.");
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Falha ao ler a chave pública RSA em {$path}.");
        }

        return $contents;
    }

    public function readPrivateKeyPem(): string
    {
        $configured = str_replace('\\n', "\n", (string) (config('passport.private_key') ?? ''));

        if ($configured !== '') {
            return $configured;
        }

        $path = Passport::keyPath('oauth-private.key');

        if (! is_file($path)) {
            throw new RuntimeException("Chave privada RSA não encontrada em {$path}.");
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Falha ao ler a chave privada RSA em {$path}.");
        }

        return $contents;
    }

    private function computeThumbprint(string $n, string $e): string
    {
        // RFC 7638 exige ordem lexicográfica das chaves obrigatórias do JWK RSA: e, kty, n
        $canonicalJson = json_encode([
            'e' => $e,
            'kty' => 'RSA',
            'n' => $n,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return $this->base64UrlEncode(hash('sha256', $canonicalJson, true));
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
