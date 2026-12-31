<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Domain;

use Symfony\Component\Uid\Uuid;

final readonly class OutboxJob
{
    /**
     * @param array<string, string> $references
     */
    public function __construct(
        public Uuid $id,
        public Uuid $tenantId,
        public ?Uuid $actorAccountId,
        public string $idempotencyKey,
        public string $messageType,
        public array $references,
    ) {
    }
}
