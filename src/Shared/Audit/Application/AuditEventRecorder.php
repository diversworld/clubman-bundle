<?php

declare(strict_types=1);

namespace App\Shared\Audit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Uid\Uuid;

final readonly class AuditEventRecorder
{
    public function __construct(private Connection $connection)
    {
    }

    public function recordRoleGrant(Uuid $tenantId, Uuid $subjectAccountId, string $roleCode, DateTimeImmutable $occurredAt): void
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,63}\z/', $roleCode) !== 1) {
            throw new InvalidArgumentException('Role audit codes must use a stable machine-readable identifier.');
        }

        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Audit events must be written in the transaction that changes the role.');
        }

        $this->connection->insert('audit_event', [
            'id' => Uuid::v7()->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'actor_account_id' => null,
            'actor_kind' => 'system',
            'subject_account_id' => $subjectAccountId->toBinary(),
            'action_code' => 'role.granted',
            'role_code' => $roleCode,
            'occurred_at' => $occurredAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
        ]);
    }
}
