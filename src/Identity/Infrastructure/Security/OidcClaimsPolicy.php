<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\OidcIdentity;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final readonly class OidcClaimsPolicy
{
    public function __construct(
        private string $issuer,
        private string $clientId,
        private ClockInterface $clock,
    ) {
    }

    /** @param array<string, mixed> $claims */
    public function assertAcceptable(array $claims, string $expectedNonce): OidcIdentity
    {
        $now = $this->clock->now()->getTimestamp();
        $audiences = $claims['aud'] ?? null;
        $validAudience = is_string($audiences)
            ? $audiences === $this->clientId
            : is_array($audiences)
                && $audiences !== []
                && count(array_filter($audiences, 'is_string')) === count($audiences)
                && in_array($this->clientId, $audiences, true);

        if (
            ($claims['iss'] ?? null) !== $this->issuer
            || !$validAudience
            || (isset($claims['azp']) && $claims['azp'] !== $this->clientId)
            || (is_array($audiences) && count($audiences) > 1 && ($claims['azp'] ?? null) !== $this->clientId)
            || !is_int($claims['exp'] ?? null)
            || $claims['exp'] <= $now
            || !is_int($claims['iat'] ?? null)
            || $claims['iat'] > $now + 30
            || $claims['iat'] < $now - 300
            || !is_string($claims['nonce'] ?? null)
            || $expectedNonce === ''
            || !hash_equals($expectedNonce, $claims['nonce'])
            || !is_string($claims['sub'] ?? null)
            || $claims['sub'] === ''
            || strlen($claims['sub']) > 255
            || !is_string($claims['sid'] ?? null)
            || $claims['sid'] === ''
            || strlen($claims['sid']) > 255
            || !is_array($claims['amr'] ?? null)
            || !in_array('mfa', $claims['amr'], true)
        ) {
            throw new CustomUserMessageAuthenticationException('Die Anmeldung konnte nicht sicher bestätigt werden.');
        }

        foreach ($claims['amr'] as $method) {
            if (!is_string($method)) {
                throw new CustomUserMessageAuthenticationException('Die Anmeldung konnte nicht sicher bestätigt werden.');
            }
        }

        return new OidcIdentity($claims['sub'], $claims['sid']);
    }
}
