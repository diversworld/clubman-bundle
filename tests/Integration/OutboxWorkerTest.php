<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Shared\Outbox\Application\OutboxJobAuthorizer;
use App\Shared\Outbox\Application\OutboxJobAuthorizerInterface;
use App\Shared\Outbox\Application\OutboxJobHandler;
use App\Shared\Outbox\Application\OutboxJobHandlerRegistry;
use App\Shared\Outbox\Application\OutboxJobProcessor;
use App\Shared\Outbox\Application\OutboxRelay;
use App\Shared\Outbox\Domain\OutboxJob;
use App\Shared\Outbox\Infrastructure\DBAL\TransactionalOutbox;
use App\Shared\Tenant\Domain\TenantContext;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Uid\Uuid;
use UnexpectedValueException;

final class OutboxWorkerTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection has an unexpected type.');
        }

        $this->connection = $connection;
    }

    public function testRelayUsesMessengerAndRequeuesAnExpiredWorkerLease(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox relay tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'relay-recovery-1',
                [],
            );
            $relay = self::getContainer()->get(OutboxRelay::class);

            self::assertSame(1, $relay->relay());
            self::assertSame(0, $relay->relay());
            self::assertSame(1, $this->queuedMessengerMessages());

            $this->connection->update('async_job', [
                'status' => 'processing',
                'lease_token' => Uuid::v7()->toBinary(),
                'lease_until' => '2020-01-01 00:00:00.000000',
            ], [
                'tenant_id' => $tenant->tenantId->toBinary(),
                'id' => $jobId->toBinary(),
            ]);

            self::assertSame(0, $relay->relay());
            self::assertSame(1, $this->queuedMessengerMessages());

            $this->connection->update('async_outbox', ['dispatched_at' => '2020-01-01 00:00:00.000000'], [
                'tenant_id' => $tenant->tenantId->toBinary(),
                'job_id' => $jobId->toBinary(),
            ]);

            self::assertSame(1, $relay->relay());
            self::assertSame(2, $this->queuedMessengerMessages());
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testCompletedJobIgnoresDuplicateDelivery(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox duplicate tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'duplicate-delivery-1',
                [],
            );
            $handler = new class implements OutboxJobHandler {
                public int $calls = 0;

                public function messageType(): string
                {
                    return 'membership.changed';
                }

                public function isAuthorized(OutboxJob $job): bool
                {
                    return true;
                }

                public function handle(OutboxJob $job): void
                {
                    ++$this->calls;
                }
            };
            $processor = $this->createProcessor($handler);

            $processor->process($tenant->tenantId, $jobId);
            $processor->process($tenant->tenantId, $jobId);

            self::assertSame(1, $handler->calls);
            self::assertSame('completed', $this->jobStatus($tenant->tenantId, $jobId));
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testActorRevocationStopsTheJobBeforeTheHandlerRuns(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox revocation tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'revoked-actor-1',
                [],
            );
            $handler = new class implements OutboxJobHandler {
                public int $calls = 0;

                public function messageType(): string
                {
                    return 'membership.changed';
                }

                public function isAuthorized(OutboxJob $job): bool
                {
                    return true;
                }

                public function handle(OutboxJob $job): void
                {
                    ++$this->calls;
                }
            };
            $this->connection->update('tenant_account', ['status' => 'revoked'], [
                'tenant_id' => $tenant->tenantId->toBinary(),
                'account_id' => $tenant->accountId->toBinary(),
            ]);

            try {
                $this->createProcessor($handler)->process($tenant->tenantId, $jobId);
                self::fail('A revoked actor must not execute a queued job.');
            } catch (UnrecoverableMessageHandlingException) {
                self::assertSame(0, $handler->calls);
                self::assertSame('failed', $this->jobStatus($tenant->tenantId, $jobId));
                self::assertSame('actor_not_authorized', $this->connection->fetchOne(
                    'SELECT last_error_code FROM async_job WHERE tenant_id = ? AND id = ?',
                    [$tenant->tenantId->toBinary(), $jobId->toBinary()],
                ));
            }
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testRetryResumesPendingJobAndCompletesIt(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox retry tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'retry-job-1',
                [],
            );
            $handler = new class implements OutboxJobHandler {
                public int $calls = 0;

                public function messageType(): string
                {
                    return 'membership.changed';
                }

                public function isAuthorized(OutboxJob $job): bool
                {
                    return true;
                }

                public function handle(OutboxJob $job): void
                {
                    ++$this->calls;
                    if ($this->calls === 1) {
                        throw new RuntimeException('Synthetic transient failure.');
                    }
                }
            };
            $processor = $this->createProcessor($handler);

            try {
                $processor->process($tenant->tenantId, $jobId);
                self::fail('The first handler failure must be retried.');
            } catch (RuntimeException $exception) {
                self::assertSame('The outbox job handler failed and Messenger will retry it.', $exception->getMessage());
            }

            self::assertSame('pending', $this->jobStatus($tenant->tenantId, $jobId));
            $processor->process($tenant->tenantId, $jobId);

            self::assertSame(2, $handler->calls);
            self::assertSame('completed', $this->jobStatus($tenant->tenantId, $jobId));
            self::assertSame(2, (int) $this->connection->fetchOne(
                'SELECT attempts FROM async_job WHERE tenant_id = ? AND id = ?',
                [$tenant->tenantId->toBinary(), $jobId->toBinary()],
            ));
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testHandlerScopeDenialStopsTheJobBeforeTheHandlerRuns(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox scope denial tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'handler-scope-denial-1',
                [],
            );
            $handler = new class implements OutboxJobHandler {
                public int $calls = 0;

                public function messageType(): string
                {
                    return 'membership.changed';
                }

                public function isAuthorized(OutboxJob $job): bool
                {
                    return false;
                }

                public function handle(OutboxJob $job): void
                {
                    ++$this->calls;
                }
            };

            try {
                $this->createProcessor($handler)->process($tenant->tenantId, $jobId);
                self::fail('A handler-specific scope denial must block the job.');
            } catch (UnrecoverableMessageHandlingException) {
                self::assertSame(0, $handler->calls);
                self::assertSame('failed', $this->jobStatus($tenant->tenantId, $jobId));
            }
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testAuthorizationCheckFailureReleasesTheLeaseAndCanRetry(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox authorization retry tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'authorization-retry-1',
                [],
            );
            $handler = new class implements OutboxJobHandler {
                public int $calls = 0;

                public function messageType(): string
                {
                    return 'membership.changed';
                }

                public function isAuthorized(OutboxJob $job): bool
                {
                    return true;
                }

                public function handle(OutboxJob $job): void
                {
                    ++$this->calls;
                }
            };
            $authorizer = new class implements OutboxJobAuthorizerInterface {
                public function isActorCurrentlyAuthorized(Uuid $tenantId, Uuid $accountId): bool
                {
                    throw new RuntimeException('Synthetic authorization database outage.');
                }
            };

            try {
                $this->createProcessor($handler, $authorizer)->process($tenant->tenantId, $jobId);
                self::fail('An authorization infrastructure error must be retried.');
            } catch (RuntimeException $exception) {
                self::assertSame('The outbox job authorization check failed and Messenger will retry it.', $exception->getMessage());
            }

            self::assertSame('pending', $this->jobStatus($tenant->tenantId, $jobId));
            self::assertSame('authorization_check_failed', $this->connection->fetchOne(
                'SELECT last_error_code FROM async_job WHERE tenant_id = ? AND id = ?',
                [$tenant->tenantId->toBinary(), $jobId->toBinary()],
            ));

            $this->createProcessor($handler)->process($tenant->tenantId, $jobId);

            self::assertSame(1, $handler->calls);
            self::assertSame('completed', $this->jobStatus($tenant->tenantId, $jobId));
        } finally {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
        }
    }

    public function testExpiredLeaseAtAttemptLimitIsMarkedFailedWithoutAnotherExecution(): void
    {
        $this->connection->beginTransaction();

        try {
            $tenant = $this->createTenantContext('Outbox crashed worker limit tenant');
            $jobId = (new TransactionalOutbox($this->connection))->enqueue(
                $tenant,
                'membership.changed',
                'crash-limit-1',
                [],
            );
            $this->connection->update('async_job', [
                'status' => 'processing',
                'attempts' => 5,
                'lease_token' => Uuid::v7()->toBinary(),
                'lease_until' => '2020-01-01 00:00:00.000000',
            ], [
                'tenant_id' => $tenant->tenantId->toBinary(),
                'id' => $jobId->toBinary(),
            ]);
            $handler = new class implements OutboxJobHandler {
                public int $calls = 0;

                public function messageType(): string
                {
                    return 'membership.changed';
                }

                public function isAuthorized(OutboxJob $job): bool
                {
                    return true;
                }

                public function handle(OutboxJob $job): void
                {
                    ++$this->calls;
                }
            };

            $this->createProcessor($handler)->process($tenant->tenantId, $jobId);

            self::assertSame(0, $handler->calls);
            self::assertSame('failed', $this->jobStatus($tenant->tenantId, $jobId));
            self::assertSame('attempt_limit_exceeded', $this->connection->fetchOne(
                'SELECT last_error_code FROM async_job WHERE tenant_id = ? AND id = ?',
                [$tenant->tenantId->toBinary(), $jobId->toBinary()],
            ));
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

    private function createProcessor(OutboxJobHandler $handler, ?OutboxJobAuthorizerInterface $authorizer = null): OutboxJobProcessor
    {
        $clock = self::getContainer()->get(\Psr\Clock\ClockInterface::class);
        if (!$clock instanceof \Psr\Clock\ClockInterface) {
            throw new UnexpectedValueException('The application clock has an unexpected type.');
        }

        return new OutboxJobProcessor(
            $this->connection,
            $clock,
            $authorizer ?? new OutboxJobAuthorizer($this->connection, $clock),
            new OutboxJobHandlerRegistry([$handler]),
        );
    }

    private function jobStatus(Uuid $tenantId, Uuid $jobId): string
    {
        $status = $this->connection->fetchOne(
            'SELECT status FROM async_job WHERE tenant_id = ? AND id = ?',
            [$tenantId->toBinary(), $jobId->toBinary()],
        );
        if (!is_string($status)) {
            throw new UnexpectedValueException('The synthetic outbox job was not found.');
        }

        return $status;
    }

    private function queuedMessengerMessages(): int
    {
        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'async'",
        );
    }
}
