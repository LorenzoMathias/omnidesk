<?php

namespace App\OAuth;

use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use SensitiveParameter;

class OidcBearerTokenResponse extends BearerTokenResponse
{
    public function __construct(
        private readonly JwksBuilder $jwksBuilder,
    ) {}

    /**
     * Injeta o id_token (OpenID Connect Core 1.0) assinado com RS256 quando o escopo "openid" está presente.
     *
     * @return array<string, mixed>
     */
    protected function getExtraParams(
        #[SensitiveParameter]
        AccessTokenEntityInterface $accessToken
    ): array {
        $scopes = array_map(
            static fn (ScopeEntityInterface $scope): string => $scope->getIdentifier(),
            $accessToken->getScopes()
        );

        if (! in_array('openid', $scopes, true)) {
            return [];
        }

        $userId = $accessToken->getUserIdentifier();

        if ($userId === null || $userId === '') {
            return [];
        }

        $user = User::query()->find($userId);

        if (! $user instanceof User) {
            return [];
        }

        $config = Configuration::forAsymmetricSigner(
            new Sha256,
            InMemory::plainText($this->jwksBuilder->readPrivateKeyPem()),
            InMemory::plainText($this->jwksBuilder->readPublicKeyPem())
        );

        $now = new DateTimeImmutable;
        $clientId = $accessToken->getClient()->getIdentifier();
        $issuer = rtrim((string) config('app.url'), '/');

        $builder = $config->builder()
            ->withHeader('kid', $this->jwksBuilder->kid())
            ->issuedBy($issuer)
            ->permittedFor($clientId)
            ->relatedTo((string) $user->getKey())
            ->issuedAt($now)
            ->expiresAt($accessToken->getExpiryDateTime())
            ->withClaim('auth_time', $now->getTimestamp());

        if (in_array('profile', $scopes, true)) {
            $builder = $builder
                ->withClaim('name', $user->name)
                ->withClaim('role', $user->role?->value ?? 'user')
                ->withClaim('updated_at', $user->updated_at?->getTimestamp() ?? $now->getTimestamp());
        }

        if (in_array('email', $scopes, true)) {
            $builder = $builder
                ->withClaim('email', $user->email)
                ->withClaim('email_verified', $user->email_verified_at !== null);
        }

        $nonce = Cache::pull(self::nonceCacheKey($clientId, (string) $user->getKey()));

        if (is_string($nonce) && $nonce !== '') {
            $builder = $builder->withClaim('nonce', $nonce);
        }

        $idToken = $builder->getToken($config->signer(), $config->signingKey());

        return [
            'id_token' => $idToken->toString(),
            'scope' => implode(' ', $scopes),
        ];
    }

    public static function nonceCacheKey(string $clientId, string $userId): string
    {
        return "oidc:nonce:{$clientId}:{$userId}";
    }
}
