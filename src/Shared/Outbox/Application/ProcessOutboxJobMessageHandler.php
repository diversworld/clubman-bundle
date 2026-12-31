<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class ProcessOutboxJobMessageHandler
{
    public function __construct(private OutboxJobProcessor $processor)
    {
    }

    public function __invoke(ProcessOutboxJobMessage $message): void
    {
        $this->processor->process(Uuid::fromString($message->tenantId), Uuid::fromString($message->jobId));
    }
}
