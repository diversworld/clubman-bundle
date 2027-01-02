<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102103000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tenant-bound append-only audit events for role grants.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE audit_event (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                actor_account_id BINARY(16) DEFAULT NULL,
                actor_kind VARCHAR(16) NOT NULL,
                subject_account_id BINARY(16) NOT NULL,
                action_code VARCHAR(64) NOT NULL,
                role_code VARCHAR(64) NOT NULL,
                occurred_at DATETIME(6) NOT NULL,
                PRIMARY KEY (id),
                INDEX idx_audit_event_tenant_time (tenant_id, occurred_at),
                CONSTRAINT chk_audit_event_actor_kind CHECK (actor_kind IN ('identity', 'system')),
                CONSTRAINT chk_audit_event_action CHECK (action_code IN ('role.granted', 'role.revoked')),
                CONSTRAINT fk_audit_event_actor_membership
                    FOREIGN KEY (tenant_id, actor_account_id)
                    REFERENCES tenant_account (tenant_id, account_id) ON DELETE RESTRICT,
                CONSTRAINT fk_audit_event_subject_membership
                    FOREIGN KEY (tenant_id, subject_account_id)
                    REFERENCES tenant_account (tenant_id, account_id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Audit history must be retained and cannot be dropped by a migration rollback.');
    }
}
