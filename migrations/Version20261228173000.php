<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228173000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tenant-scoped role assignments for identity accounts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE tenant_account_role (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                role_code VARCHAR(64) NOT NULL,
                valid_from DATE NOT NULL,
                valid_to DATE DEFAULT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_tenant_account_role_tenant_id_id (tenant_id, id),
                UNIQUE INDEX uq_tenant_account_role_account_role (tenant_id, account_id, role_code),
                INDEX idx_tenant_account_role_account (tenant_id, account_id),
                CONSTRAINT chk_tenant_account_role_code CHECK (role_code IN ('club_admin')),
                CONSTRAINT chk_tenant_account_role_validity CHECK (valid_to IS NULL OR valid_to >= valid_from),
                CONSTRAINT fk_tenant_account_role_membership FOREIGN KEY (tenant_id, account_id) REFERENCES tenant_account (tenant_id, account_id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE tenant_account_role');
    }
}
