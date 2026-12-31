<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Identity\Domain\User;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final class TenantTestData
{
    public static function createIdentity(Connection $connection): User
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $user = new User('https://identity.example.test', 'synthetic-' . bin2hex(random_bytes(12)), $now);

        $connection->insert('identity_account', [
            'id' => $user->getId()->toBinary(),
            'issuer' => $user->getIssuer(),
            'subject' => $user->getSubject(),
            'status' => User::STATUS_ACTIVE,
            'session_version' => 1,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $user;
    }

    public static function createClub(
        Connection $connection,
        User       $user,
        string     $name,
        string     $membershipStatus = 'active',
        ?string    $membershipValidFrom = null,
        ?string    $membershipValidTo = null,
        ?string    $roleValidFrom = null,
        ?string    $roleValidTo = null,
        ?string    $timeZone = 'Europe/Berlin',
        ?string    $currency = 'EUR',
        ?int       $fiscalYearStartMonth = 1,
        ?int       $fiscalYearStartDay = 1,
    ): Uuid
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $today = $now->format('Y-m-d');
        $tenantId = Uuid::v7();
        $membershipId = Uuid::v7();
        $roleId = Uuid::v7();
        $settingsId = Uuid::v7();

        $connection->insert('tenant', [
            'id' => $tenantId->toBinary(),
            'slug' => 'synthetic-' . bin2hex(random_bytes(8)),
            'name' => $name,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $connection->insert('tenant_account', [
            'id' => $membershipId->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'status' => $membershipStatus,
            'valid_from' => $membershipValidFrom ?? $today,
            'valid_to' => $membershipValidTo,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $connection->insert('tenant_account_role', [
            'id' => $roleId->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'role_code' => 'club_admin',
            'valid_from' => $roleValidFrom ?? $today,
            'valid_to' => $roleValidTo,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $connection->insert('tenant_settings', [
            'id' => $settingsId->toBinary(),
            'tenant_id' => $tenantId->toBinary(),
            'time_zone' => $timeZone,
            'currency' => $currency,
            'fiscal_year_start_month' => $fiscalYearStartMonth,
            'fiscal_year_start_day' => $fiscalYearStartDay,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        return $tenantId;
    }
}
