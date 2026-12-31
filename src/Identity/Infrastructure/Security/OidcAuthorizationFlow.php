<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\OidcIdentity;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final readonly class OidcAuthorizationFlow
{
    private const string SESSION_KEY = 'oidc.authorization_request';
    private const int REQUEST_TTL_SECONDS = 300;

    public function __construct(
        private OidcConfiguration $configuration,
        private OidcProviderClient $provider,
        private OidcClaimsPolicy $claimsPolicy,
        private ClockInterface $clock,
    ) {
    }

    public function start(SessionInterface $session): string
    {
        $this->configuration->assertUsable();

        $state = self::base64UrlEncode(random_bytes(32));
        $nonce = self::base64UrlEncode(random_bytes(32));
        $codeVerifier = self::base64UrlEncode(random_bytes(32));
        $codeChallenge = self::base64UrlEncode(hash('sha256', $codeVerifier, true));

        $session->set(self::SESSION_KEY, [
            'state' => $state,
            'nonce' => $nonce,
            'code_verifier' => $codeVerifier,
            'created_at' => $this->clock->now()->getTimestamp(),
        ]);

        return $this->provider->createAuthorizationUri([
            'response_type' => 'code',
            'scope' => 'openid',
            'redirect_uri' => $this->configuration->getRedirectUri(),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /** @param array<string, mixed> $callbackParameters */
    public function complete(SessionInterface $session, array $callbackParameters): OidcIdentity
    {
        $this->configuration->assertUsable();
        $pending = $session->get(self::SESSION_KEY);
        $session->remove(self::SESSION_KEY);

        if (
            !is_array($pending)
            || !is_string($pending['state'] ?? null)
            || !is_string($pending['nonce'] ?? null)
            || !is_string($pending['code_verifier'] ?? null)
            || !is_int($pending['created_at'] ?? null)
            || $pending['created_at'] > $this->clock->now()->getTimestamp()
            || $pending['created_at'] < $this->clock->now()->getTimestamp() - self::REQUEST_TTL_SECONDS
        ) {
            throw new CustomUserMessageAuthenticationException('Die Anmeldung konnte nicht sicher bestätigt werden.');
        }

        $state = $callbackParameters['state'] ?? null;
        $code = $callbackParameters['code'] ?? null;
        if (
            !is_string($state)
            || !hash_equals($pending['state'], $state)
            || !is_string($code)
            || $code === ''
            || strlen($code) > 4096
            || isset($callbackParameters['error'])
        ) {
            throw new CustomUserMessageAuthenticationException('Die Anmeldung konnte nicht sicher bestätigt werden.');
        }

        $claims = $this->provider->exchangeAuthorizationCode(
            ['code' => $code, 'state' => $state],
            [
                'state' => $pending['state'],
                'nonce' => $pending['nonce'],
                'code_verifier' => $pending['code_verifier'],
            ],
        );

        return $this->claimsPolicy->assertAcceptable($claims, $pending['nonce']);
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
