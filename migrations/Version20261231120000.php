<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist OIDC back-channel logout token identifiers for replay protection.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE oidc_logout_token_jti (
                id BINARY(16) NOT NULL,
                issuer VARBINARY(512) NOT NULL,
                jti VARBINARY(255) NOT NULL,
                issued_at DATETIME(6) NOT NULL,
                expires_at DATETIME(6) NOT NULL,
                PRIMARY KEY(id),
                UNIQUE KEY uq_oidc_logout_token_jti (issuer, jti),
                KEY idx_oidc_logout_token_expires_at (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Do not remove the OIDC logout replay history without a retention and replay-risk review.');
    }
}