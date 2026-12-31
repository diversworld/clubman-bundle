<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230161500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bind optional job actors to memberships in the same tenant.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE async_job
                ADD COLUMN actor_account_id BINARY(16) DEFAULT NULL AFTER tenant_id,
                ADD INDEX idx_async_job_actor (tenant_id, actor_account_id),
                ADD CONSTRAINT fk_async_job_actor FOREIGN KEY (tenant_id, actor_account_id)
                    REFERENCES tenant_account (tenant_id, account_id) ON DELETE RESTRICT
            SQL);
    }

    public function down(Schema $schema): void
    {
        $jobsWithActors = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM async_job WHERE actor_account_id IS NOT NULL');
        if ($jobsWithActors > 0) {
            $this->throwIrreversibleMigrationException('Job actor references exist; preserve them before reverting this migration.');
        }

        $this->addSql(<<<'SQL'
            ALTER TABLE async_job
                DROP FOREIGN KEY fk_async_job_actor,
                DROP INDEX idx_async_job_actor,
                DROP COLUMN actor_account_id
            SQL);
    }
}