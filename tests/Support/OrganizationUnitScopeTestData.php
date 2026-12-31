<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final class OrganizationUnitScopeTestData
{
    public static function createMembership(Connection $connection, User $user, Uuid $tenantId): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $connection->insert('tenant_account', [
            'id' => Uuid::v7()->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'status' => 'active',
            'valid_from' => $now->format('Y-m-d'),
            'valid_to' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public static function createTrainerRole(Connection $connection, User $user, Uuid $tenantId): void
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $connection->insert('tenant_account_role', [
            'id' => Uuid::v7()->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'role_code' => 'trainer',
            'valid_from' => $now->format('Y-m-d'),
            'valid_to' => null,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public static function createUnit(Connection $connection, Uuid $tenantId, string $name): Uuid
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $unitId = Uuid::v7();
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $connection->insert('organization_unit', [
            'id' => $unitId->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'parent_id' => null,
            'name' => $name,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $unitId;
    }

    public static function createTrainerScope(
        Connection $connection,
        User $user,
        Uuid $tenantId,
        Uuid $unitId,
        ?string $validTo = null,
    ): Uuid {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $scopeId = Uuid::v7();
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $connection->insert('tenant_account_role_scope', [
            'id' => $scopeId->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'role_code' => 'trainer',
            'organization_unit_id' => $unitId->toBinary(),
            'valid_from' => $now->format('Y-m-d'),
            'valid_to' => $validTo,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $scopeId;
    }
}
