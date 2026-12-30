<?php

declare(strict_types=1);

namespace App\Organisation\Application;

final readonly class TenantSettings
{
    public function __construct(
        public ?string $timeZone,
        public ?string $currency,
        public ?int $fiscalYearStartMonth,
        public ?int $fiscalYearStartDay,
    ) {
    }
}
