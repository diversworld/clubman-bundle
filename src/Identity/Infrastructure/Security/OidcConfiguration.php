<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use LogicException;

final readonly class OidcConfiguration
{
    public function __construct(
        private bool $enabled,
        private string $issuer,
        private string $clientId,
        private string $clientSecret,
        private string $redirectUri,
        private string $postLogoutRedirectUri,
        private string $tokenEndpointAuthMethod,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getIssuer(): string
    {
        return $this->issuer;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getClientSecret(): string
    {
        return $this->clientSecret;
    }

    public function getRedirectUri(): string
    {
        return $this->redirectUri;
    }

    public function getPostLogoutRedirectUri(): string
    {
        return $this->postLogoutRedirectUri;
    }

    public function getTokenEndpointAuthMethod(): string
    {
        return $this->tokenEndpointAuthMethod;
    }

    public function assertUsable(): void
    {
        if (
            !$this->enabled
            || $this->clientId === ''
            || $this->clientSecret === ''
            || !in_array($this->tokenEndpointAuthMethod, ['client_secret_basic', 'client_secret_post'], true)
        ) {
            throw new LogicException('OIDC is disabled or its client configuration is incomplete.');
        }

        $this->assertHttpsUri($this->issuer);
        $this->assertHttpsUri($this->redirectUri);
        $this->assertHttpsUri($this->postLogoutRedirectUri);
    }

    private function assertHttpsUri(string $uri): void
    {
        $parts = parse_url($uri);
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || !isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
        ) {
            throw new LogicException('OIDC issuer and redirect URIs must be absolute HTTPS URLs.');
        }
    }
}
