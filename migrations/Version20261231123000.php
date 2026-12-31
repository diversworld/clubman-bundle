<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231123000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bind OIDC provider session IDs to revocable application sessions.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE oidc_logout_token_jti
                ADD COLUMN provider_sid VARBINARY(255) NOT NULL DEFAULT '' AFTER issuer,
                ADD KEY idx_oidc_logout_token_session (issuer, provider_sid)
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE identity_account_oidc_session (
                id BINARY(16) NOT NULL,
                account_id BINARY(16) NOT NULL,
                issuer VARBINARY(512) NOT NULL,
                provider_sid VARBINARY(255) NOT NULL,
                session_binding BINARY(32) NOT NULL,
                created_at DATETIME(6) NOT NULL,
                revoked_at DATETIME(6) DEFAULT NULL,
                PRIMARY KEY(id),
                UNIQUE KEY uq_identity_oidc_account_binding (account_id, session_binding),
                KEY idx_identity_oidc_provider_session (issuer, provider_sid, revoked_at),
                CONSTRAINT fk_identity_oidc_session_account
                    FOREIGN KEY (account_id) REFERENCES identity_account (id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Do not remove provider-session associations or logout tombstones without a session-revocation review.');
    }
}