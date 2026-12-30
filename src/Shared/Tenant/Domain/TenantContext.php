<?php

declare(strict_types=1);

namespace App\Shared\Tenant\Domain;

use Symfony\Component\Uid\Uuid;

final readonly class TenantContext
{
    public function __construct(
        public Uuid $tenantId,
        public Uuid $accountId,
        public string $slug,
        public string $name,
    ) {
    }
}