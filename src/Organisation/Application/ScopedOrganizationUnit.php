<?php

declare(strict_types=1);

namespace App\Organisation\Application;

use Symfony\Component\Uid\Uuid;

final readonly class ScopedOrganizationUnit
{
    public function __construct(public Uuid $id, public string $name)
    {
    }
}
