<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the initial identity, tenant and organisation tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE tenant (
                id BINARY(16) NOT NULL,
                slug VARCHAR(80) NOT NULL,
                name VARCHAR(160) NOT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_tenant_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE identity_account (
                id BINARY(16) NOT NULL,
                issuer VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                subject VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_identity_account_issuer_subject (issuer, subject)
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE tenant_account (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                status VARCHAR(16) NOT NULL,
                valid_from DATE NOT NULL,
                valid_to DATE DEFAULT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_tenant_account_tenant_id_id (tenant_id, id),
                UNIQUE INDEX uq_tenant_account_tenant_account (tenant_id, account_id),
                INDEX idx_tenant_account_account (account_id),
                CONSTRAINT chk_tenant_account_status CHECK (status IN ('active', 'suspended', 'revoked')),
                CONSTRAINT chk_tenant_account_validity CHECK (valid_to IS NULL OR valid_to >= valid_from),
                CONSTRAINT fk_tenant_account_tenant FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE RESTRICT,
                CONSTRAINT fk_tenant_account_account FOREIGN KEY (account_id) REFERENCES identity_account (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE organization_unit (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                parent_id BINARY(16) DEFAULT NULL,
                name VARCHAR(160) NOT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_organization_unit_tenant_id_id (tenant_id, id),
                INDEX idx_organization_unit_tenant_parent (tenant_id, parent_id),
                CONSTRAINT chk_organization_unit_name CHECK (CHAR_LENGTH(TRIM(name)) > 0),
                CONSTRAINT fk_organization_unit_tenant FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE RESTRICT,
                CONSTRAINT fk_organization_unit_parent FOREIGN KEY (tenant_id, parent_id) REFERENCES organization_unit (tenant_id, id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE organization_unit');
        $this->addSql('DROP TABLE tenant_account');
        $this->addSql('DROP TABLE identity_account');
        $this->addSql('DROP TABLE tenant');
    }
}
