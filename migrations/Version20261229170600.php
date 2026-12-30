<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229170600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tenant-scoped settings for timezone, currency and fiscal-year configuration.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE tenant_settings (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                time_zone VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
                currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
                fiscal_year_start_month TINYINT UNSIGNED DEFAULT NULL,
                fiscal_year_start_day TINYINT UNSIGNED DEFAULT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_tenant_settings_tenant_id (tenant_id),
                CONSTRAINT chk_tenant_settings_currency CHECK (currency IS NULL OR currency REGEXP '^[A-Z]{3}$'),
                CONSTRAINT chk_tenant_settings_fiscal_year CHECK (
                    (fiscal_year_start_month IS NULL AND fiscal_year_start_day IS NULL)
                    OR (
                        fiscal_year_start_month IS NOT NULL AND fiscal_year_start_day IS NOT NULL
                        AND fiscal_year_start_month BETWEEN 1 AND 12 AND fiscal_year_start_day BETWEEN 1 AND 31
                    )
                ),
                CONSTRAINT fk_tenant_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL
        );

        $this->addSql(<<<'SQL'
            INSERT INTO tenant_settings (id, tenant_id, created_at, updated_at)
            SELECT UNHEX(REPLACE(UUID(), '-', '')), tenant.id, tenant.created_at, tenant.updated_at
            FROM tenant
            SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE tenant_settings');
    }
}
