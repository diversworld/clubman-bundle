<?php

declare(strict_types=1);

namespace App\Identity\Domain;

final readonly class OidcIdentity
{
    public function __construct(
        public string $subject,
        public string $sessionId,
    ) {
    }
}