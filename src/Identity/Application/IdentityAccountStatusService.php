<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Domain\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use LogicException;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class IdentityAccountStatusService
{
    public function __construct(private Connection $connection)
    {
    }

    public function suspend(Uuid $accountId): void
    {
        $this->transition($accountId, User::STATUS_SUSPENDED);
    }

    public function reactivate(Uuid $accountId): void
    {
        $this->transition($accountId, User::STATUS_ACTIVE);
    }

    public function revoke(Uuid $accountId): void
    {
        $this->transition($accountId, User::STATUS_REVOKED);
    }

    public function revokeSessions(Uuid $accountId): void
    {
        $this->connection->beginTransaction();

        try {
            $record = $this->lockAccount($accountId);
            if ($record['status'] === User::STATUS_REVOKED) {
                throw new LogicException('A revoked identity account cannot have its sessions changed.');
            }

            $this->incrementSessionVersion($accountId);
            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    private function transition(Uuid $accountId, string $targetStatus): void
    {
        $this->connection->beginTransaction();

        try {
            $record = $this->lockAccount($accountId);
            $currentStatus = (string) $record['status'];
            if ($currentStatus === $targetStatus) {
                $this->connection->commit();

                return;
            }

            $allowedTransitions = [
                User::STATUS_ACTIVE => [User::STATUS_SUSPENDED, User::STATUS_REVOKED],
                User::STATUS_SUSPENDED => [User::STATUS_ACTIVE, User::STATUS_REVOKED],
                User::STATUS_REVOKED => [],
            ];
            if (!in_array($targetStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
                throw new LogicException('The identity account status transition is not allowed.');
            }

            $this->connection->executeStatement(<<<'SQL'
                UPDATE identity_account
                SET status = :status, session_version = session_version + 1,
                    updated_at = :updated_at, row_version = row_version + 1
                WHERE id = :id
                SQL, [
                    'status' => $targetStatus,
                    'updated_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
                    'id' => $accountId->toBinary(),
                ]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    /** @return array{status: string} */
    private function lockAccount(Uuid $accountId): array
    {
        $record = $this->connection->fetchAssociative(<<<'SQL'
            SELECT status
            FROM identity_account
            WHERE id = :id
            FOR UPDATE
            SQL, ['id' => $accountId->toBinary()]);

        if ($record === false) {
            throw new RuntimeException('The identity account does not exist.');
        }

        return ['status' => (string) $record['status']];
    }

    private function incrementSessionVersion(Uuid $accountId): void
    {
        $this->connection->executeStatement(<<<'SQL'
            UPDATE identity_account
            SET session_version = session_version + 1,
                updated_at = :updated_at, row_version = row_version + 1
            WHERE id = :id
            SQL, [
                'updated_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
                'id' => $accountId->toBinary(),
            ]);
    }
}
