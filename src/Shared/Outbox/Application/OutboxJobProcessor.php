<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use App\Shared\Outbox\Domain\OutboxJob;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use LogicException;
use RuntimeException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;
use Throwable;
use Psr\Clock\ClockInterface;
use UnexpectedValueException;

final readonly class OutboxJobProcessor
{
    private const MAX_ATTEMPTS = 5;
    private const LEASE_SECONDS = 300;

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        private OutboxJobAuthorizerInterface $authorizer,
        private OutboxJobHandlerRegistry $handlers,
    ) {
    }

    public function process(Uuid $tenantId, Uuid $jobId): void
    {
        $claim = $this->claim($tenantId, $jobId);
        if ($claim === null) {
            return;
        }

        $job = $claim['job'];
        if ($job->actorAccountId === null) {
            $this->reject($tenantId, $jobId, $claim['leaseToken'], 'actor_not_authorized', 'The job actor no longer has an active tenant role.');
        }

        try {
            $actorAuthorized = $this->authorizer->isActorCurrentlyAuthorized($tenantId, $job->actorAccountId);
        } catch (Throwable $exception) {
            $this->retryOrFail(
                $tenantId,
                $jobId,
                $claim['leaseToken'],
                $claim['attempt'],
                'authorization_check_failed',
                'The outbox job authorization check failed and Messenger will retry it.',
                $exception,
            );
        }

        if (!$actorAuthorized) {
            $this->reject($tenantId, $jobId, $claim['leaseToken'], 'actor_not_authorized', 'The job actor no longer has an active tenant role.');
        }

        $handler = $this->handlers->find($job->messageType);
        if ($handler === null) {
            $this->reject($tenantId, $jobId, $claim['leaseToken'], 'handler_not_registered', 'No handler is registered for this job type.');
        }

        try {
            $handlerAuthorized = $handler->isAuthorized($job);
        } catch (Throwable $exception) {
            $this->retryOrFail(
                $tenantId,
                $jobId,
                $claim['leaseToken'],
                $claim['attempt'],
                'handler_authorization_check_failed',
                'The outbox job scope check failed and Messenger will retry it.',
                $exception,
            );
        }

        if (!$handlerAuthorized) {
            $this->reject($tenantId, $jobId, $claim['leaseToken'], 'handler_not_authorized', 'The job handler denied this actor or object scope.');
        }

        try {
            $handler->handle($job);
        } catch (UnrecoverableMessageHandlingException $exception) {
            if (!$this->finish($tenantId, $jobId, $claim['leaseToken'], 'failed', 'handler_rejected')) {
                throw new RuntimeException('The job lease changed before the handler rejection could be recorded.', 0, $exception);
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->retryOrFail(
                $tenantId,
                $jobId,
                $claim['leaseToken'],
                $claim['attempt'],
                'handler_failed',
                'The outbox job handler failed and Messenger will retry it.',
                $exception,
            );
        }

        if (!$this->finish($tenantId, $jobId, $claim['leaseToken'], 'completed', null)) {
            throw new RuntimeException('The job lease changed before completion could be recorded.');
        }
    }

    private function reject(Uuid $tenantId, Uuid $jobId, Uuid $leaseToken, string $errorCode, string $message): never
    {
        if (!$this->finish($tenantId, $jobId, $leaseToken, 'failed', $errorCode)) {
            throw new RuntimeException('The job lease changed before the authorization failure could be recorded.');
        }

        throw new UnrecoverableMessageHandlingException($message);
    }

    private function retryOrFail(
        Uuid $tenantId,
        Uuid $jobId,
        Uuid $leaseToken,
        int $attempt,
        string $errorCode,
        string $retryMessage,
        Throwable $exception,
    ): never {
        $terminal = $attempt >= self::MAX_ATTEMPTS;
        if (!$this->finish(
            $tenantId,
            $jobId,
            $leaseToken,
            $terminal ? 'failed' : 'pending',
            $errorCode,
        )) {
            throw new RuntimeException('The job lease changed before the failed attempt could be recorded.', 0, $exception);
        }

        if ($terminal) {
            throw new UnrecoverableMessageHandlingException('The job failed after the configured attempt limit.', 0, $exception);
        }

        throw new RuntimeException($retryMessage, 0, $exception);
    }

    /**
     * @return array{job: OutboxJob, leaseToken: Uuid, attempt: int}|null
     */
    private function claim(Uuid $tenantId, Uuid $jobId): ?array
    {
        $this->connection->beginTransaction();

        try {
            $row = $this->connection->fetchAssociative(<<<'SQL'
                SELECT id, tenant_id, actor_account_id, idempotency_key, message_type, references_json,
                    status, attempts, available_at, lease_until, row_version
                FROM async_job
                WHERE tenant_id = :tenant_id AND id = :job_id
                FOR UPDATE
                SQL, [
                    'tenant_id' => $tenantId->toBinary(),
                    'job_id' => $jobId->toBinary(),
                ]);

            if ($row === false || in_array($row['status'], ['completed', 'failed'], true)) {
                $this->connection->commit();

                return null;
            }

            $now = $this->now();
            if ($row['status'] === 'processing' && is_string($row['lease_until']) && $row['lease_until'] > $now->format('Y-m-d H:i:s.u')) {
                $this->connection->commit();

                return null;
            }

            if ($row['status'] === 'pending' && is_string($row['available_at']) && $row['available_at'] > $now->format('Y-m-d H:i:s.u')) {
                $delay = max(1000, ((new DateTimeImmutable($row['available_at'], new DateTimeZone('UTC')))->getTimestamp() - $now->getTimestamp()) * 1000);
                $this->connection->commit();
                throw new RecoverableMessageHandlingException('The job is not available yet.', 0, null, $delay);
            }

            if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
                $this->connection->update('async_job', [
                    'status' => 'failed',
                    'lease_token' => null,
                    'lease_until' => null,
                    'last_error_code' => 'attempt_limit_exceeded',
                    'updated_at' => $now->format('Y-m-d H:i:s.u'),
                    'row_version' => (int) $row['row_version'] + 1,
                ], [
                    'tenant_id' => $tenantId->toBinary(),
                    'id' => $jobId->toBinary(),
                ]);
                $this->connection->commit();

                return null;
            }

            $attempt = (int) $row['attempts'] + 1;
            $leaseToken = Uuid::v7();
            $leaseUntil = $now->modify('+' . self::LEASE_SECONDS . ' seconds')->format('Y-m-d H:i:s.u');
            $this->connection->update('async_job', [
                'status' => 'processing',
                'attempts' => $attempt,
                'lease_token' => $leaseToken->toBinary(),
                'lease_until' => $leaseUntil,
                'updated_at' => $now->format('Y-m-d H:i:s.u'),
                'last_error_code' => null,
                'row_version' => (int) $row['row_version'] + 1,
            ], [
                'tenant_id' => $tenantId->toBinary(),
                'id' => $jobId->toBinary(),
            ]);

            $references = json_decode((string) $row['references_json'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($references)) {
                throw new UnexpectedValueException('Stored job references must be a JSON object.');
            }

            $job = new OutboxJob(
                Uuid::fromBinary((string) $row['id']),
                Uuid::fromBinary((string) $row['tenant_id']),
                is_string($row['actor_account_id']) ? Uuid::fromBinary($row['actor_account_id']) : null,
                (string) $row['idempotency_key'],
                (string) $row['message_type'],
                $references,
            );
            $this->connection->commit();

            return ['job' => $job, 'leaseToken' => $leaseToken, 'attempt' => $attempt];
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }

    private function finish(Uuid $tenantId, Uuid $jobId, Uuid $leaseToken, string $status, ?string $errorCode): bool
    {
        if (!in_array($status, ['pending', 'completed', 'failed'], true)) {
            throw new LogicException('Unsupported terminal outbox job state.');
        }

        $now = $this->now()->format('Y-m-d H:i:s.u');
        $affected = $this->connection->executeStatement(<<<'SQL'
            UPDATE async_job
            SET status = :status, available_at = :available_at, lease_token = NULL, lease_until = NULL,
                last_error_code = :last_error_code, updated_at = :updated_at, row_version = row_version + 1
            WHERE tenant_id = :tenant_id AND id = :job_id AND status = 'processing' AND lease_token = :lease_token
            SQL, [
                'status' => $status,
                'available_at' => $now,
                'last_error_code' => $errorCode,
                'updated_at' => $now,
                'tenant_id' => $tenantId->toBinary(),
                'job_id' => $jobId->toBinary(),
                'lease_token' => $leaseToken->toBinary(),
            ]);

        return $affected === 1;
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
    }
}
