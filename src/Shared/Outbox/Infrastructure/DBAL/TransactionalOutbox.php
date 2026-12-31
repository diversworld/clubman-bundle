<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Infrastructure\DBAL;

use App\Shared\Outbox\Domain\IdempotencyKeyConflict;
use App\Shared\Tenant\Domain\TenantContext;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class TransactionalOutbox
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param array<string, string> $references UUID references only; message bodies and personal data are not accepted
     */
    public function enqueue(
        TenantContext $tenant,
        string $messageType,
        string $idempotencyKey,
        array $references,
    ): Uuid {
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Outbox jobs must be enqueued within the owning business transaction.');
        }

        $this->validateMessageType($messageType);
        $this->validateIdempotencyKey($idempotencyKey);
        $referencesJson = $this->encodeReferences($references);
        $jobId = Uuid::v7();
        $outboxId = Uuid::v7();
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timestamp = $now->format('Y-m-d H:i:s.u');

        $this->connection->beginTransaction();

        try {
            $this->connection->insert('async_job', [
                'id' => $jobId->toBinary(),
                'tenant_id' => $tenant->tenantId->toBinary(),
                'actor_account_id' => $tenant->accountId->toBinary(),
                'idempotency_key' => $idempotencyKey,
                'message_type' => $messageType,
                'references_json' => $referencesJson,
                'status' => 'pending',
                'attempts' => 0,
                'available_at' => $timestamp,
                'lease_token' => null,
                'lease_until' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
            $this->connection->insert('async_outbox', [
                'id' => $outboxId->toBinary(),
                'tenant_id' => $tenant->tenantId->toBinary(),
                'job_id' => $jobId->toBinary(),
                'created_at' => $timestamp,
                'dispatched_at' => null,
            ]);
            $this->connection->commit();

            return $jobId;
        } catch (UniqueConstraintViolationException $exception) {
            $this->connection->rollBack();

            return $this->resolveDuplicate($tenant, $idempotencyKey, $messageType, $referencesJson, $exception);
        } catch (Throwable $exception) {
            $this->connection->rollBack();

            throw $exception;
        }
    }

    private function validateMessageType(string $messageType): void
    {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,190}$/D', $messageType) !== 1) {
            throw new InvalidArgumentException('Message type must be a lowercase, stable identifier.');
        }
    }

    private function validateIdempotencyKey(string $idempotencyKey): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('Idempotency key must be 1–128 printable ASCII characters.');
        }
    }

    /**
     * @param array<string, string> $references
     */
    private function encodeReferences(array $references): string
    {
        foreach ($references as $name => $reference) {
            if (!is_string($name) || preg_match('/^[a-z][a-z0-9_]*_id$/D', $name) !== 1) {
                throw new InvalidArgumentException('Job references must use *_id field names.');
            }
            if (!is_string($reference) || !Uuid::isValid($reference)) {
                throw new InvalidArgumentException('Job references must contain UUID strings.');
            }

            $references[$name] = Uuid::fromString($reference)->toRfc4122();
        }

        ksort($references, SORT_STRING);

        return json_encode($references, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @throws UniqueConstraintViolationException
     */
    private function resolveDuplicate(
        TenantContext $tenant,
        string $idempotencyKey,
        string $messageType,
        string $referencesJson,
        UniqueConstraintViolationException $originalException,
    ): Uuid {
        $existing = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT id, message_type, references_json
                FROM async_job
                WHERE tenant_id = :tenant_id AND idempotency_key = :idempotency_key
                FOR UPDATE
                SQL,
            [
                'tenant_id' => $tenant->tenantId->toBinary(),
                'idempotency_key' => $idempotencyKey,
            ],
        );

        if ($existing === false) {
            throw $originalException;
        }

        if ($existing['message_type'] !== $messageType || !hash_equals($referencesJson, (string) $existing['references_json'])) {
            throw new IdempotencyKeyConflict('The idempotency key is already associated with a different job.');
        }

        return Uuid::fromBinary((string) $existing['id']);
    }
}