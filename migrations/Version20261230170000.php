<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261230170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the Symfony Doctrine Messenger transport and safe job failure metadata.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE async_job
                ADD COLUMN last_error_code VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL AFTER row_version
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                body LONGTEXT NOT NULL,
                headers LONGTEXT NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL,
                available_at DATETIME NOT NULL,
                delivered_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                INDEX idx_messenger_messages_delivery (queue_name, available_at, delivered_at, id)
            ) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public function down(Schema $schema): void
    {
        $queuedMessages = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM messenger_messages');
        $annotatedJobs = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM async_job WHERE last_error_code IS NOT NULL');
        if ($queuedMessages > 0 || $annotatedJobs > 0) {
            $this->throwIrreversibleMigrationException('Messenger messages or job failure metadata exist; preserve them before reverting this migration.');
        }

        $this->addSql('DROP TABLE messenger_messages');
        $this->addSql('ALTER TABLE async_job DROP COLUMN last_error_code');
    }
}
