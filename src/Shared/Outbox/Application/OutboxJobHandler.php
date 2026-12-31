<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use App\Shared\Outbox\Domain\OutboxJob;

interface OutboxJobHandler
{
    public function messageType(): string;

    public function isAuthorized(OutboxJob $job): bool;

    /**
     * Implementations must make effects idempotent by the job ID and recheck action-specific permissions.
     * External systems must receive an idempotency key where supported; exactly-once delivery is not guaranteed.
     */
    public function handle(OutboxJob $job): void;
}
