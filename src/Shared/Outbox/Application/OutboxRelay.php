<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class OutboxRelay
{
    public function __construct(
        private Connection $connection,
        private MessageBusInterface $messageBus,
        private ClockInterface $clock,
    ) {
    }

    public function relay(int $limit = 100): int
    {
        if ($limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Relay limit must be between 1 and 1000.');
        }

        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        $this->connection->beginTransaction();

        try {
            $rows = $this->connection->fetchAllAssociative(<<<'SQL'
                SELECT outbox.id, outbox.tenant_id, outbox.job_id
                FROM async_outbox AS outbox
                INNER JOIN async_job AS job
                    ON job.tenant_id = outbox.tenant_id AND job.id = outbox.job_id
                WHERE (
                    job.status = 'pending' AND job.available_at <= :pending_now
                    AND (outbox.dispatched_at IS NULL OR outbox.dispatched_at <= DATE_SUB(:stale_now, INTERVAL 5 MINUTE))
                ) OR (
                    job.status = 'processing' AND job.lease_until <= :lease_now
                    AND (outbox.dispatched_at IS NULL OR outbox.dispatched_at <= DATE_SUB(:stale_now, INTERVAL 5 MINUTE))
                )
                ORDER BY outbox.created_at, outbox.id
                LIMIT :limit
                FOR UPDATE SKIP LOCKED
                SQL, [
                    'pending_now' => $now,
                    'stale_now' => $now,
                    'lease_now' => $now,
                    'limit' => $limit,
                ], [
                    'limit' => ParameterType::INTEGER,
                ]);

            foreach ($rows as $row) {
                $tenantId = Uuid::fromBinary((string) $row['tenant_id']);
                $jobId = Uuid::fromBinary((string) $row['job_id']);
                $this->messageBus->dispatch(new ProcessOutboxJobMessage($jobId->toRfc4122(), $tenantId->toRfc4122()));
                $this->connection->executeStatement(<<<'SQL'
                    UPDATE async_outbox
                    SET dispatched_at = :dispatched_at, row_version = row_version + 1
                    WHERE tenant_id = :tenant_id AND job_id = :job_id AND id = :outbox_id
                    SQL, [
                        'dispatched_at' => $now,
                        'tenant_id' => $tenantId->toBinary(),
                        'job_id' => $jobId->toBinary(),
                        'outbox_id' => $row['id'],
                    ]);
            }

            $this->connection->commit();

            return count($rows);
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }
}
