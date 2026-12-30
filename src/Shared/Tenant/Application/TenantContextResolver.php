<?php

declare(strict_types=1);

namespace App\Shared\Tenant\Application;

use App\Identity\Domain\User;
use App\Shared\Tenant\Domain\TenantContext;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

final readonly class TenantContextResolver
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    public function resolveForClub(string $clubId, UserInterface $user): ?TenantContext
    {
        if (!$user instanceof User) {
            return null;
        }

        try {
            $tenantId = Uuid::fromString($clubId);
        } catch (InvalidArgumentException) {
            return null;
        }

        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT tenant.id AS tenant_id, tenant.slug, tenant.name, membership.account_id,
                settings.time_zone, membership.valid_from AS membership_from, membership.valid_to AS membership_to,
                membership_role.valid_from AS role_from, membership_role.valid_to AS role_to
            FROM tenant
            INNER JOIN tenant_settings AS settings ON settings.tenant_id = tenant.id
            INNER JOIN tenant_account AS membership
                ON membership.tenant_id = tenant.id
            INNER JOIN tenant_account_role AS membership_role
                ON membership_role.tenant_id = membership.tenant_id
                AND membership_role.account_id = membership.account_id
            WHERE tenant.id = :tenant_id
                AND membership.account_id = :account_id
                AND membership.status = 'active'
                AND membership_role.role_code = 'club_admin'
            LIMIT 1
            SQL, [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $user->getId()->toBinary(),
            ]);

        if (!is_array($row) || !is_string($row['tenant_id'] ?? null) || !is_string($row['account_id'] ?? null)
            || !is_string($row['membership_from'] ?? null) || !is_string($row['role_from'] ?? null)
            || ($row['membership_to'] !== null && !is_string($row['membership_to']))
            || ($row['role_to'] !== null && !is_string($row['role_to']))
        ) {
            return null;
        }

        $timeZone = $row['time_zone'] ?? 'UTC';
        if (!is_string($timeZone) || !in_array($timeZone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }

        $today = $this->clock->now()->setTimezone(new DateTimeZone($timeZone))->format('Y-m-d');
        if ($row['membership_from'] > $today || ($row['membership_to'] !== null && $row['membership_to'] < $today)
            || $row['role_from'] > $today || ($row['role_to'] !== null && $row['role_to'] < $today)
        ) {
            return null;
        }

        return new TenantContext(
            Uuid::fromBinary($row['tenant_id']),
            Uuid::fromBinary($row['account_id']),
            (string) $row['slug'],
            (string) $row['name'],
        );
    }
}
