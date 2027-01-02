<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Shared\Audit\Application\AuditEventRecorder;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class AuditEventRecorderTest extends TestCase
{
    public function testRoleGrantIsRecordedAsStructuredTenantBoundEventInUtc(): void
    {
        $tenantId = Uuid::v7();
        $accountId = Uuid::v7();
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('insert')->with('audit_event', self::callback(
            static function (array $event) use ($tenantId, $accountId): bool {
                self::assertSame($tenantId->toBinary(), $event['tenant_id']);
                self::assertSame($accountId->toBinary(), $event['subject_account_id']);
                self::assertNull($event['actor_account_id']);
                self::assertSame('system', $event['actor_kind']);
                self::assertSame('role.granted', $event['action_code']);
                self::assertSame('club_admin', $event['role_code']);
                self::assertSame('2027-01-02 10:00:00.123456', $event['occurred_at']);
                self::assertSame(['id', 'tenant_id', 'actor_account_id', 'actor_kind', 'subject_account_id', 'action_code', 'role_code', 'occurred_at'], array_keys($event));

                return true;
            },
        ));

        $recorder = new AuditEventRecorder($connection);
        $recorder->recordRoleGrant(
            $tenantId,
            $accountId,
            'club_admin',
            new DateTimeImmutable('2027-01-02T11:00:00.123456+01:00'),
        );
    }

    public function testAuditEventCannotBeRecordedOutsideTheRoleTransaction(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('isTransactionActive')->willReturn(false);
        $connection->expects(self::never())->method('insert');

        $recorder = new AuditEventRecorder($connection);

        $this->expectException(LogicException::class);
        $recorder->recordRoleGrant(Uuid::v7(), Uuid::v7(), 'club_admin', new DateTimeImmutable());
    }
}
