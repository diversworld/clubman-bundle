<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add tenant-bound job and transactional outbox persistence.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE async_job (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                idempotency_key VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                message_type VARCHAR(191) NOT NULL,
                references_json LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                status VARCHAR(16) NOT NULL,
                attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                available_at DATETIME(6) NOT NULL,
                lease_token BINARY(16) DEFAULT NULL,
                lease_until DATETIME(6) DEFAULT NULL,
                created_at DATETIME(6) NOT NULL,
                updated_at DATETIME(6) NOT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_async_job_tenant_id_id (tenant_id, id),
                UNIQUE INDEX uq_async_job_idempotency (tenant_id, idempotency_key),
                INDEX idx_async_job_available (tenant_id, status, available_at),
                CONSTRAINT chk_async_job_references_json CHECK (JSON_VALID(references_json)),
                CONSTRAINT chk_async_job_status CHECK (status IN ('pending', 'processing', 'completed', 'failed')),
                CONSTRAINT chk_async_job_lease CHECK (
                    (lease_token IS NULL AND lease_until IS NULL)
                    OR (lease_token IS NOT NULL AND lease_until IS NOT NULL)
                ),
                CONSTRAINT fk_async_job_tenant FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE async_outbox (
                id BINARY(16) NOT NULL,
                tenant_id BINARY(16) NOT NULL,
                job_id BINARY(16) NOT NULL,
                created_at DATETIME(6) NOT NULL,
                dispatched_at DATETIME(6) DEFAULT NULL,
                row_version INT UNSIGNED NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE INDEX uq_async_outbox_tenant_id_id (tenant_id, id),
                UNIQUE INDEX uq_async_outbox_job (tenant_id, job_id),
                INDEX idx_async_outbox_pending (tenant_id, dispatched_at, created_at),
                CONSTRAINT fk_async_outbox_tenant FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE RESTRICT,
                CONSTRAINT fk_async_outbox_job FOREIGN KEY (tenant_id, job_id)
                    REFERENCES async_job (tenant_id, id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $jobCount = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM async_job');
        $outboxCount = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM async_outbox');
        if ($jobCount > 0 || $outboxCount > 0) {
            $this->throwIrreversibleMigrationException('Jobs or outbox entries exist; preserve them before reverting this migration.');
        }

        $this->addSql('DROP TABLE async_outbox');
        $this->addSql('DROP TABLE async_job');
    }
}