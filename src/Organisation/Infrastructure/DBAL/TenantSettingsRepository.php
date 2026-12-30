<?php

declare(strict_types=1);

namespace App\Organisation\Infrastructure\DBAL;

use App\Organisation\Application\TenantSettings;
use App\Shared\Tenant\Domain\TenantContext;
use Doctrine\DBAL\Connection;

final readonly class TenantSettingsRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findForTenant(TenantContext $tenantContext): ?TenantSettings
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT time_zone, currency, fiscal_year_start_month, fiscal_year_start_day
            FROM tenant_settings
            WHERE tenant_id = :tenant_id
            SQL, ['tenant_id' => $tenantContext->tenantId->toBinary()]);

        if (!is_array($row)) {
            return null;
        }

        return new TenantSettings(
            is_string($row['time_zone']) ? $row['time_zone'] : null,
            is_string($row['currency']) ? $row['currency'] : null,
            $row['fiscal_year_start_month'] === null ? null : (int) $row['fiscal_year_start_month'],
            $row['fiscal_year_start_day'] === null ? null : (int) $row['fiscal_year_start_day'],
        );
    }
}
