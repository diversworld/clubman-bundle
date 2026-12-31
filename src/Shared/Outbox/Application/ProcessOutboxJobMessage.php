<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

final readonly class ProcessOutboxJobMessage
{
    public function __construct(public string $jobId, public string $tenantId)
    {
    }
}
