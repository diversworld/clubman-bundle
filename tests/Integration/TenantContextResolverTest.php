<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Organisation\Infrastructure\DBAL\TenantSettingsRepository;
use App\Shared\Tenant\Application\TenantContextResolver;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use UnexpectedValueException;

final class TenantContextResolverTest extends KernelTestCase
{
    public function testContextsAndSettingsRemainBoundToTheirOwnTenants(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $userA = TenantTestData::createIdentity($connection);
            $tenantA = TenantTestData::createClub($connection, $userA, 'Tenant A', currency: 'EUR');
            $userB = TenantTestData::createIdentity($connection);
            $tenantB = TenantTestData::createClub(
                $connection,
                $userB,
                'Tenant B',
                timeZone: 'America/Chicago',
                currency: 'USD',
                fiscalYearStartMonth: 7,
                fiscalYearStartDay: 1,
            );

            $resolver = self::getContainer()->get(TenantContextResolver::class);
            $settingsRepository = self::getContainer()->get(TenantSettingsRepository::class);
            if (!$resolver instanceof TenantContextResolver || !$settingsRepository instanceof TenantSettingsRepository) {
                throw new UnexpectedValueException('A tenant service has an unexpected type.');
            }

            $contextA = $resolver->resolveForClub($tenantA->toRfc4122(), $userA);
            $contextB = $resolver->resolveForClub($tenantB->toRfc4122(), $userB);

            self::assertNotNull($contextA);
            self::assertNotNull($contextB);
            self::assertSame($tenantA->toRfc4122(), $contextA->tenantId->toRfc4122());
            self::assertSame($tenantB->toRfc4122(), $contextB->tenantId->toRfc4122());
            self::assertNull($resolver->resolveForClub($tenantB->toRfc4122(), $userA));

            $settingsA = $settingsRepository->findForTenant($contextA);
            $settingsB = $settingsRepository->findForTenant($contextB);
            self::assertNotNull($settingsA);
            self::assertNotNull($settingsB);
            self::assertSame('EUR', $settingsA->currency);
            self::assertSame('Europe/Berlin', $settingsA->timeZone);
            self::assertSame('USD', $settingsB->currency);
            self::assertSame('America/Chicago', $settingsB->timeZone);
            self::assertSame(7, $settingsB->fiscalYearStartMonth);
        } finally {
            $connection->rollBack();
        }
    }

    public function testRevokedAndExpiredMembershipsOrRolesDoNotResolve(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $revokedUser = TenantTestData::createIdentity($connection);
            $revokedTenant = TenantTestData::createClub($connection, $revokedUser, 'Revoked tenant', membershipStatus: 'revoked');
            $expiredMembershipUser = TenantTestData::createIdentity($connection);
            $expiredMembershipTenant = TenantTestData::createClub(
                $connection,
                $expiredMembershipUser,
                'Expired membership tenant',
                membershipValidFrom: '2000-01-01',
                membershipValidTo: '2000-12-31',
            );
            $expiredRoleUser = TenantTestData::createIdentity($connection);
            $expiredRoleTenant = TenantTestData::createClub(
                $connection,
                $expiredRoleUser,
                'Expired role tenant',
                roleValidFrom: '2000-01-01',
                roleValidTo: '2000-12-31',
            );

            $resolver = self::getContainer()->get(TenantContextResolver::class);
            if (!$resolver instanceof TenantContextResolver) {
                throw new UnexpectedValueException('The tenant context resolver has an unexpected type.');
            }

            self::assertNull($resolver->resolveForClub($revokedTenant->toRfc4122(), $revokedUser));
            self::assertNull($resolver->resolveForClub($expiredMembershipTenant->toRfc4122(), $expiredMembershipUser));
            self::assertNull($resolver->resolveForClub($expiredRoleTenant->toRfc4122(), $expiredRoleUser));
            self::assertNull($resolver->resolveForClub('not-a-uuid', $revokedUser));
        } finally {
            $connection->rollBack();
        }
    }

    public function testValidityUsesClubCalendarDayAndUtcForUnsetTimeZone(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $chicago = TenantTestData::createClub(
                $connection, $user, 'Chicago', membershipValidFrom: '2025-01-01', membershipValidTo: '2025-12-31',
                roleValidFrom: '2025-01-01', roleValidTo: '2025-12-31', timeZone: 'America/Chicago',
            );
            $berlin = TenantTestData::createClub(
                $connection, $user, 'Berlin', membershipValidFrom: '2026-01-01', roleValidFrom: '2026-01-01',
                timeZone: 'Europe/Berlin',
            );
            $fallback = TenantTestData::createClub(
                $connection, $user, 'UTC fallback', membershipValidFrom: '2026-01-01', roleValidFrom: '2026-01-01',
                timeZone: null,
            );
            $invalid = TenantTestData::createClub(
                $connection, $user, 'Invalid zone', membershipValidFrom: '2026-01-01', roleValidFrom: '2026-01-01',
                timeZone: 'not/a-real-zone',
            );
            $membershipExpires = TenantTestData::createClub(
                $connection, $user, 'Membership expiry', membershipValidFrom: '2025-01-01', membershipValidTo: '2025-12-31',
                roleValidFrom: '2025-01-01', timeZone: null,
            );
            $roleExpires = TenantTestData::createClub(
                $connection, $user, 'Role expiry', membershipValidFrom: '2025-01-01', roleValidFrom: '2025-01-01',
                roleValidTo: '2025-12-31', timeZone: null,
            );
            $summerBerlin = TenantTestData::createClub(
                $connection, $user, 'Summer Berlin', membershipValidFrom: '2026-07-01', roleValidFrom: '2026-07-01',
                timeZone: 'Europe/Berlin',
            );
            $summerUtc = TenantTestData::createClub(
                $connection, $user, 'Summer UTC', membershipValidFrom: '2026-07-01', roleValidFrom: '2026-07-01',
                timeZone: null,
            );

            $clock = new MockClock('2025-12-31 23:30:00 UTC');
            $resolver = new TenantContextResolver($connection, $clock);

            self::assertNotNull($resolver->resolveForClub($chicago->toRfc4122(), $user));
            self::assertNotNull($resolver->resolveForClub($berlin->toRfc4122(), $user));
            self::assertNull($resolver->resolveForClub($fallback->toRfc4122(), $user));
            self::assertNotNull($resolver->resolveForClub($membershipExpires->toRfc4122(), $user));
            self::assertNotNull($resolver->resolveForClub($roleExpires->toRfc4122(), $user));

            $clock->modify('+1 hour');
            self::assertNotNull($resolver->resolveForClub($fallback->toRfc4122(), $user));
            self::assertNull($resolver->resolveForClub($invalid->toRfc4122(), $user));
            self::assertNull($resolver->resolveForClub($membershipExpires->toRfc4122(), $user));
            self::assertNull($resolver->resolveForClub($roleExpires->toRfc4122(), $user));

            $clock->modify('+5 hours 30 minutes');
            self::assertNull($resolver->resolveForClub($chicago->toRfc4122(), $user));

            $summerResolver = new TenantContextResolver($connection, new MockClock('2026-06-30 22:30:00 UTC'));
            self::assertNotNull($summerResolver->resolveForClub($summerBerlin->toRfc4122(), $user));
            self::assertNull($summerResolver->resolveForClub($summerUtc->toRfc4122(), $user));
        } finally {
            $connection->rollBack();
        }
    }
}