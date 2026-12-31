<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final readonly class OidcLogoutTokenPolicy
{
    private const string BACKCHANNEL_LOGOUT_EVENT = 'http://schemas.openid.net/event/backchannel-logout';
    private const int MAX_TOKEN_AGE_SECONDS = 300;

    public function __construct(
        private string $issuer,
        private string $clientId,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $claims
     * @return array{issuer: string, subject: string, sid: string, jti: string, issued_at: int, expires_at: int}
     */
    public function assertAcceptable(array $claims): array
    {
        $now = $this->clock->now()->getTimestamp();
        $audiences = $claims['aud'] ?? null;
        $validAudience = is_string($audiences)
            ? $audiences === $this->clientId
            : is_array($audiences)
                && $audiences !== []
                && count(array_filter($audiences, 'is_string')) === count($audiences)
                && in_array($this->clientId, $audiences, true);
        $events = $claims['events'] ?? null;
        $logoutEvent = is_array($events) ? ($events[self::BACKCHANNEL_LOGOUT_EVENT] ?? null) : null;
        $issuedAt = $claims['iat'] ?? null;
        $expiresAt = $claims['exp'] ?? null;
        $subject = $claims['sub'] ?? null;
        $sessionId = $claims['sid'] ?? null;
        $jti = $claims['jti'] ?? null;

        if (
            ($claims['iss'] ?? null) !== $this->issuer
            || !$validAudience
            || (isset($claims['azp']) && $claims['azp'] !== $this->clientId)
            || (is_array($audiences) && count($audiences) > 1 && ($claims['azp'] ?? null) !== $this->clientId)
            || !is_int($issuedAt)
            || $issuedAt > $now + 30
            || $issuedAt < $now - self::MAX_TOKEN_AGE_SECONDS
            || !is_int($expiresAt)
            || $expiresAt <= $now
            || !is_string($subject)
            || $subject === ''
            || strlen($subject) > 255
            || !is_string($sessionId)
            || $sessionId === ''
            || strlen($sessionId) > 255
            || !is_string($jti)
            || $jti === ''
            || strlen($jti) > 255
            || !is_array($events)
            || $logoutEvent !== []
            || array_key_exists('nonce', $claims)
        ) {
            throw new CustomUserMessageAuthenticationException('Der OIDC-Abmeldeaufruf konnte nicht sicher bestätigt werden.');
        }

        return [
            'issuer' => $this->issuer,
            'subject' => $subject,
            'sid' => $sessionId,
            'jti' => $jti,
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
        ];
    }
}