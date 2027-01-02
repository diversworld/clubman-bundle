<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Session;

use App\Identity\Domain\User;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use LogicException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class OidcApplicationSessionRegistry
{
    public function __construct(
        private Connection     $connection,
        private ClockInterface $clock,
        private string         $sessionBindingKey,
    )
    {
    }

    public function register(
        Uuid   $accountId,
        string $issuer,
        string $subject,
        string $providerSessionId,
        string $applicationSessionId,
    ): string
    {
        if (
            $this->sessionBindingKey === ''
            || $issuer === ''
            || strlen($issuer) > 512
            || $subject === ''
            || strlen($subject) > 255
            || $providerSessionId === ''
            || strlen($providerSessionId) > 255
            || $applicationSessionId === ''
        ) {
            throw new LogicException('The OIDC application session cannot be registered safely.');
        }

        $sessionBinding = hash_hmac('sha256', $applicationSessionId, $this->sessionBindingKey, true);
        $this->connection->beginTransaction();

        try {
            $account = $this->connection->fetchAssociative(<<<'SQL'
                SELECT status, issuer, subject
                FROM identity_account
                WHERE id = :id
                FOR UPDATE
                SQL, ['id' => $accountId->toBinary()]);
            if (
                $account === false
                || $account['status'] !== User::STATUS_ACTIVE
                || $account['issuer'] !== $issuer
                || $account['subject'] !== $subject
            ) {
                throw new LogicException('The OIDC identity changed before its application session was registered.');
            }

            $revokedSession = $this->connection->fetchOne(<<<'SQL'
                SELECT 1
                FROM oidc_logout_token_jti
                WHERE issuer = :issuer AND provider_sid = :provider_sid
                LIMIT 1
                FOR UPDATE
                SQL, ['issuer' => $issuer, 'provider_sid' => $providerSessionId]);
            if ($revokedSession !== false) {
                throw new LogicException('The OIDC provider session has already been logged out.');
            }

            $this->connection->executeStatement(<<<'SQL'
                INSERT INTO identity_account_oidc_session
                    (id, account_id, issuer, provider_sid, session_binding, created_at)
                VALUES (:id, :account_id, :issuer, :provider_sid, :session_binding, :created_at)
                SQL, [
                'id' => Uuid::v7()->toBinary(),
                'account_id' => $accountId->toBinary(),
                'issuer' => $issuer,
                'provider_sid' => $providerSessionId,
                'session_binding' => $sessionBinding,
                'created_at' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
            ]);
            $this->connection->commit();

            return $sessionBinding;
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    public function revoke(
        Uuid   $accountId,
        string $issuer,
        string $subject,
        string $providerSessionId,
        string $sessionBinding,
    ): bool
    {
        if (
            $issuer === ''
            || strlen($issuer) > 512
            || $subject === ''
            || strlen($subject) > 255
            || $providerSessionId === ''
            || strlen($providerSessionId) > 255
            || strlen($sessionBinding) !== 32
        ) {
            throw new LogicException('The OIDC application session cannot be revoked safely.');
        }

        $this->connection->beginTransaction();

        try {
            $account = $this->connection->fetchAssociative(<<<'SQL'
                SELECT issuer, subject
                FROM identity_account
                WHERE id = :id
                FOR UPDATE
                SQL, ['id' => $accountId->toBinary()]);
            if ($account === false || $account['issuer'] !== $issuer || $account['subject'] !== $subject) {
                $this->connection->commit();

                return false;
            }

            $revoked = $this->connection->executeStatement(<<<'SQL'
                UPDATE identity_account_oidc_session
                SET revoked_at = :revoked_at
                WHERE account_id = :account_id
                  AND BINARY issuer = BINARY :issuer
                  AND BINARY provider_sid = BINARY :provider_sid
                  AND session_binding = :session_binding
                  AND revoked_at IS NULL
                SQL, [
                'revoked_at' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
                'account_id' => $accountId->toBinary(),
                'issuer' => $issuer,
                'provider_sid' => $providerSessionId,
                'session_binding' => $sessionBinding,
            ]);
            $this->connection->commit();

            return $revoked > 0;
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }
}
