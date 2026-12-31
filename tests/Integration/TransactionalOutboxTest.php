<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Shared\Outbox\Domain\IdempotencyKeyConflict;
use App\Shared\Outbox\Infrastructure\DBAL\TransactionalOutbox;
use App\Shared\Tenant\Domain\TenantContext;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use InvalidArgumentException;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;
use UnexpectedValueException;

final class TransactionalOutboxTest extends KernelTestCase
{
    private Connection $connection;

    private TransactionalOutbox $outbox;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection has an unexpected type.');
        }

        $this->connection = $connection;
        $this->outbox = new TransactionalOutbox($connection);
    }

    public function testRequiresAnExistingBusinessTransaction(): void
    {
        $this->expectException(LogicException::class);

        $this->outbox->enqueue(
            new TenantContext(Uuid::v7(), Uuid::v7(), 'synthetic', 'Synthetic club'),
            'membership.changed',
            'membership-1',
            [],
        );
    }

    public function testJobAndOutboxRollBackWithTheOwningBusinessTransaction(): void
    {
        $this->connection->beginTransaction();
        $tenantId = null;

        try {
            $tenant = $this->createTenantContext('Outbox rollback tenant');
            $tenantId = $tenant->tenantId;
            $jobId = $this->outbox->enqueue(
                $tenant,
                'membership.changed',
                'membership-rollback-1',
                ['membership_id' => Uuid::v7()->toRfc4122()],
            );

            self::assertSame(1, $this->countForTenant('async_job', $tenant->tenantId));
            self::assertSame(1, $this->countForTenant('async_outbox', $tenant->tenantId));
            self::assertSame('pending', $this->connection->fetchOne(
                'SELECT status FROM async_job WHERE tenant_id = ? AND id = ?',
                [$tenant->tenantId->toBinary(), $jobId->toBinary()],
            ));
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }

        self::assertNotNull($tenantId);
        self::assertSame(0, $this->countForTenant('async_job', $tenantId));
        self::assertSame(0, $this->countForTenant('async_outbox', $tenantId));
    }

    public function testIdempotencyIsTenantScopedAndIdenticalRequestsReturnTheSameJob(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenantA = $this->createTenantContext('Outbox tenant A');
            $tenantB = $this->createTenantContext('Outbox tenant B');
            $references = ['member_id' => Uuid::v7()->toRfc4122()];

            $jobA = $this->outbox->enqueue($tenantA, 'membership.changed', 'same-key', $references);
            $sameJobA = $this->outbox->enqueue($tenantA, 'membership.changed', 'same-key', $references);
            $jobB = $this->outbox->enqueue($tenantB, 'membership.changed', 'same-key', $references);

            self::assertSame($jobA->toRfc4122(), $sameJobA->toRfc4122());
            self::assertNotSame($jobA->toRfc4122(), $jobB->toRfc4122());
            self::assertSame(1, $this->countForTenant('async_job', $tenantA->tenantId));
            self::assertSame(1, $this->countForTenant('async_outbox', $tenantA->tenantId));
            self::assertSame(1, $this->countForTenant('async_job', $tenantB->tenantId));
            self::assertSame(1, $this->countForTenant('async_outbox', $tenantB->tenantId));
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testReusingAnIdempotencyKeyForDifferentJobDataIsRejected(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox conflict tenant');
            $this->outbox->enqueue($tenant, 'membership.changed', 'same-key', []);

            try {
                $this->outbox->enqueue($tenant, 'membership.removed', 'same-key', []);
                self::fail('A conflicting idempotency key must not enqueue another job.');
            } catch (IdempotencyKeyConflict) {
                self::assertSame(1, $this->countForTenant('async_job', $tenant->tenantId));
                self::assertSame(1, $this->countForTenant('async_outbox', $tenant->tenantId));
            }
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testRejectsNonReferencePayloadFields(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = new TenantContext(Uuid::v7(), Uuid::v7(), 'synthetic', 'Synthetic club');

            try {
                $this->outbox->enqueue($tenant, 'membership.changed', 'payload-1', ['email' => 'member@example.test']);
                self::fail('Message contents and personal data must not be accepted as job references.');
            } catch (InvalidArgumentException) {
                self::assertTrue($this->connection->isTransactionActive());
            }
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testUnknownTenantCannotPersistAJob(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = new TenantContext(Uuid::v7(), Uuid::v7(), 'unknown', 'Unknown club');

            try {
                $this->outbox->enqueue($tenant, 'membership.changed', 'unknown-tenant-1', []);
                self::fail('A job must reference an existing tenant.');
            } catch (ForeignKeyConstraintViolationException) {
                self::assertTrue($this->connection->isTransactionActive());
            }
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testAccountFromAnotherTenantCannotBeUsedForAJob(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenantA = $this->createTenantContext('Outbox actor tenant A');
            $tenantB = $this->createTenantContext('Outbox actor tenant B');
            $mismatchedContext = new TenantContext(
                $tenantA->tenantId,
                $tenantB->accountId,
                $tenantA->slug,
                $tenantA->name,
            );

            try {
                $this->outbox->enqueue($mismatchedContext, 'membership.changed', 'foreign-actor-1', []);
                self::fail('An account from another tenant must not be used for a job.');
            } catch (ForeignKeyConstraintViolationException) {
                self::assertTrue($this->connection->isTransactionActive());
                self::assertSame(0, $this->countForTenant('async_job', $tenantA->tenantId));
            }
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    private function createTenantContext(string $name): TenantContext
    {
        $account = TenantTestData::createIdentity($this->connection);
        $tenantId = TenantTestData::createClub($this->connection, $account, $name);

        return new TenantContext($tenantId, $account->getId(), $tenantId->toRfc4122(), $name);
    }

    private function countForTenant(string $table, Uuid $tenantId): int
    {
        if (!in_array($table, ['async_job', 'async_outbox'], true)) {
            throw new UnexpectedValueException('Unexpected table name in outbox test.');
        }

        return (int) $this->connection->fetchOne(
            sprintf('SELECT COUNT(*) FROM %s WHERE tenant_id = ?', $table),
            [$tenantId->toBinary()],
        );
    }
}