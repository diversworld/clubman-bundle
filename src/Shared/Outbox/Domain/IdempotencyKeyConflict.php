<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Domain;

use RuntimeException;

final class IdempotencyKeyConflict extends RuntimeException
{
}