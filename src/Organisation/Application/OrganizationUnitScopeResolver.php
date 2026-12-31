<?php

declare(strict_types=1);

namespace App\Organisation\Application;

use App\Identity\Domain\User;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

final readonly class OrganizationUnitScopeResolver
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    /**
     * @return list<ScopedOrganizationUnit>|null Null means the account has no current scope for this club.
     */
    public function resolveForClub(string $clubId, UserInterface $user): ?array
    {
        if (!$user instanceof User) {
            return null;
        }

        try {
            $tenantId = Uuid::fromString($clubId);
        } catch (InvalidArgumentException) {
            return null;
        }

        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT settings.time_zone, membership.valid_from AS membership_from, membership.valid_to AS membership_to,
                membership_role.valid_from AS role_from, membership_role.valid_to AS role_to,
                role_scope.valid_from AS scope_from, role_scope.valid_to AS scope_to,
                organization_unit.id AS unit_id, organization_unit.name AS unit_name
            FROM tenant
            INNER JOIN tenant_settings AS settings ON settings.tenant_id = tenant.id
            INNER JOIN tenant_account AS membership
                ON membership.tenant_id = tenant.id
            INNER JOIN tenant_account_role AS membership_role
                ON membership_role.tenant_id = membership.tenant_id
                AND membership_role.account_id = membership.account_id
                AND membership_role.role_code = 'trainer'
            INNER JOIN tenant_account_role_scope AS role_scope
                ON role_scope.tenant_id = membership_role.tenant_id
                AND role_scope.account_id = membership_role.account_id
                AND role_scope.role_code = membership_role.role_code
            INNER JOIN organization_unit
                ON organization_unit.tenant_id = role_scope.tenant_id
                AND organization_unit.id = role_scope.organization_unit_id
            WHERE tenant.id = :tenant_id
                AND membership.account_id = :account_id
                AND membership.status = 'active'
            SQL, [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $user->getId()->toBinary(),
            ]);

        if ($rows === []) {
            return null;
        }

        $timeZone = $rows[0]['time_zone'] ?? 'UTC';
        if (!is_string($timeZone) || !in_array($timeZone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return null;
        }

        $today = $this->clock->now()->setTimezone(new DateTimeZone($timeZone))->format('Y-m-d');
        $units = [];
        foreach ($rows as $row) {
            if (!is_string($row['membership_from'] ?? null) || !is_string($row['role_from'] ?? null)
                || !is_string($row['scope_from'] ?? null) || !is_string($row['unit_id'] ?? null)
                || !is_string($row['unit_name'] ?? null)
                || ($row['membership_to'] !== null && !is_string($row['membership_to']))
                || ($row['role_to'] !== null && !is_string($row['role_to']))
                || ($row['scope_to'] !== null && !is_string($row['scope_to']))
            ) {
                return null;
            }

            if (!$this->isValidToday($row['membership_from'], $row['membership_to'], $today)
                || !$this->isValidToday($row['role_from'], $row['role_to'], $today)
                || !$this->isValidToday($row['scope_from'], $row['scope_to'], $today)
            ) {
                continue;
            }

            $unit = new ScopedOrganizationUnit(Uuid::fromBinary($row['unit_id']), $row['unit_name']);
            $units[$unit->id->toBinary()] = $unit;
        }

        return $units === [] ? null : array_values($units);
    }

    private function isValidToday(string $validFrom, ?string $validTo, string $today): bool
    {
        return $validFrom <= $today && ($validTo === null || $validTo >= $today);
    }
}
