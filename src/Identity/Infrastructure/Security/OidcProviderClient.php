<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

interface OidcProviderClient
{
    /** @param array<string, string> $parameters */
    public function createAuthorizationUri(array $parameters): string;

    /**
     * @param array<string, string> $parameters
     * @param array<string, mixed> $authSession
     * @return array<string, mixed>
     */
    public function exchangeAuthorizationCode(array $parameters, array $authSession): array;

    /** @return array<string, mixed> */
    public function verifyBackchannelLogoutToken(string $logoutToken): array;

    public function createLogoutUri(?string $logoutHint = null): ?string;
}
