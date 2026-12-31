<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230171500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add identity account status and a session revocation version.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE identity_account
                ADD COLUMN status VARCHAR(16) NOT NULL DEFAULT 'active' AFTER subject,
                ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER status,
                ADD CONSTRAINT chk_identity_account_status CHECK (status IN ('active', 'suspended', 'revoked'))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $changedAccounts = (int) $this->connection->fetchOne(<<<'SQL'
            SELECT COUNT(*) FROM identity_account
            WHERE status <> 'active' OR session_version <> 1
            SQL);
        if ($changedAccounts > 0) {
            $this->throwIrreversibleMigrationException('Identity account suspensions, revocations or session invalidations exist; preserve them before reverting this migration.');
        }

        $this->addSql('ALTER TABLE identity_account DROP CONSTRAINT chk_identity_account_status, DROP COLUMN session_version, DROP COLUMN status');
    }
}
