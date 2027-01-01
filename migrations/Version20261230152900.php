<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230152900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tenant-bound trainer organization-unit scopes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tenant_account_role DROP CONSTRAINT chk_tenant_account_role_code');
        $this->addSql(<<<'SQL'
            ALTER TABLE tenant_account_role
                ADD CONSTRAINT chk_tenant_account_role_code CHECK (role_code IN ('club_admin', 'trainer'))
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE tenant_account_role_scope (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                role_code VARCHAR(64) NOT NULL,
                organization_unit_id BINARY(16) NOT NULL,
                valid_from DATE NOT NULL,
                valid_to DATE DEFAULT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_tenant_account_role_scope_tenant_id_id (tenant_id, id),
                UNIQUE INDEX uq_tenant_account_role_scope_assignment (tenant_id, account_id, role_code, organization_unit_id, valid_from),
                INDEX idx_tenant_account_role_scope_account (tenant_id, account_id, role_code),
                INDEX idx_tenant_account_role_scope_unit (tenant_id, organization_unit_id),
                CONSTRAINT chk_tenant_account_role_scope_role CHECK (role_code = 'trainer'),
                CONSTRAINT chk_tenant_account_role_scope_validity CHECK (valid_to IS NULL OR valid_to >= valid_from),
                CONSTRAINT fk_tenant_account_role_scope_role FOREIGN KEY (tenant_id, account_id, role_code)
                    REFERENCES tenant_account_role (tenant_id, account_id, role_code) ON DELETE RESTRICT,
                CONSTRAINT fk_tenant_account_role_scope_unit FOREIGN KEY (tenant_id, organization_unit_id)
                    REFERENCES organization_unit (tenant_id, id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $trainerRoles = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM tenant_account_role WHERE role_code = 'trainer'");
        if ($trainerRoles > 0) {
            $this->throwIrreversibleMigrationException('Trainer roles exist; remove them explicitly before reverting the scope migration.');
        }

        $this->addSql('DROP TABLE tenant_account_role_scope');
        $this->addSql('ALTER TABLE tenant_account_role DROP CONSTRAINT chk_tenant_account_role_code');
        $this->addSql(<<<'SQL'
            ALTER TABLE tenant_account_role
                ADD CONSTRAINT chk_tenant_account_role_code CHECK (role_code = 'club_admin')
            SQL);
    }
}
