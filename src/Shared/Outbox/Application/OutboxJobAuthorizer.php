<?php

declare(strict_types=1);

namespace App\Shared\Outbox\Application;

use DateTimeZone;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final readonly class OutboxJobAuthorizer implements OutboxJobAuthorizerInterface
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    public function isActorCurrentlyAuthorized(Uuid $tenantId, Uuid $accountId): bool
    {
        $membership = $this->connection->fetchAssociative(<<<'SQL'
            SELECT membership.status, membership.valid_from, membership.valid_to, settings.time_zone
            FROM tenant_account AS membership
            INNER JOIN tenant_settings AS settings ON settings.tenant_id = membership.tenant_id
            WHERE membership.tenant_id = :tenant_id AND membership.account_id = :account_id
            LIMIT 1
            SQL, [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $accountId->toBinary(),
            ]);

        if (!is_array($membership) || $membership['status'] !== 'active'
            || !is_string($membership['valid_from'] ?? null)
            || ($membership['valid_to'] !== null && !is_string($membership['valid_to']))
        ) {
            return false;
        }

        $timeZone = $membership['time_zone'] ?? 'UTC';
        if (!is_string($timeZone) || !in_array($timeZone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return false;
        }

        $today = $this->clock->now()->setTimezone(new DateTimeZone($timeZone))->format('Y-m-d');
        if ($membership['valid_from'] > $today || ($membership['valid_to'] !== null && $membership['valid_to'] < $today)) {
            return false;
        }

        return (int) $this->connection->fetchOne(<<<'SQL'
            SELECT COUNT(*)
            FROM tenant_account_role
            WHERE tenant_id = :tenant_id AND account_id = :account_id
                AND valid_from <= :today AND (valid_to IS NULL OR valid_to >= :today)
            SQL, [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $accountId->toBinary(),
                'today' => $today,
            ]) > 0;
    }
}
