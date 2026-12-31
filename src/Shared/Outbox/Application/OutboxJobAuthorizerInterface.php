<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use Symfony\Component\Uid\Uuid;

interface OutboxJobAuthorizerInterface
{
    public function isActorCurrentlyAuthorized(Uuid $tenantId, Uuid $accountId): bool;
}
