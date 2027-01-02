<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Identity\Domain\User;
use App\Organisation\Application\OrganizationUnitScopeResolver;
use App\Shared\Tenant\Application\TenantContextResolver;
use App\Shared\Tenant\Security\TenantAccessVoter;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Uid\Uuid;

final class TenantAccessVoterTest extends TestCase
{
    public function testActiveClubAdministratorIsGrantedOnlyTheRequestedTenant(): void
    {
        $tenantId = Uuid::v7();
        $user = new User('https://identity.example.test/', 'synthetic-admin');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAssociative')->willReturn([
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'slug' => 'club-a',
            'name' => 'Club A',
            'time_zone' => null,
            'membership_from' => '2020-01-01',
            'membership_to' => null,
            'role_from' => '2020-01-01',
            'role_to' => null,
        ]);
        $voter = $this->createVoter($connection);

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $voter->vote($this->token($user), $tenantId->toRfc4122(), [TenantAccessVoter::TENANT_ADMIN_ACCESS]),
        );
    }

    public function testExpiredClubAdministratorIsDenied(): void
    {
        $tenantId = Uuid::v7();
        $user = new User('https://identity.example.test/', 'synthetic-expired-admin');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAssociative')->willReturn([
            'tenant_id' => $tenantId->toBinary(),
            'account_id' => $user->getId()->toBinary(),
            'slug' => 'club-a',
            'name' => 'Club A',
            'time_zone' => null,
            'membership_from' => '2020-01-01',
            'membership_to' => null,
            'role_from' => '2020-01-01',
            'role_to' => '2020-12-31',
        ]);
        $voter = $this->createVoter($connection);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $voter->vote($this->token($user), $tenantId->toRfc4122(), [TenantAccessVoter::TENANT_ADMIN_ACCESS]),
        );
    }

    public function testTrainerIsGrantedOnlyWhenAValidScopedUnitExists(): void
    {
        $tenantId = Uuid::v7();
        $user = new User('https://identity.example.test/', 'synthetic-trainer');
        $unitId = Uuid::v7();
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')->willReturn([[
            'time_zone' => null,
            'membership_from' => '2020-01-01',
            'membership_to' => null,
            'role_from' => '2020-01-01',
            'role_to' => null,
            'scope_from' => '2020-01-01',
            'scope_to' => null,
            'unit_id' => $unitId->toBinary(),
            'unit_name' => 'U12',
        ]]);
        $voter = $this->createVoter($connection);

        self::assertSame(
            VoterInterface::ACCESS_GRANTED,
            $voter->vote($this->token($user), $tenantId->toRfc4122(), [TenantAccessVoter::ORGANIZATION_UNITS_ACCESS]),
        );
    }

    public function testTrainerWithoutCurrentScopeIsDeniedAndUnknownPermissionAbstains(): void
    {
        $tenantId = Uuid::v7();
        $user = new User('https://identity.example.test/', 'synthetic-unscoped-trainer');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')->willReturn([]);
        $voter = $this->createVoter($connection);
        $token = $this->token($user);

        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $voter->vote($token, $tenantId->toRfc4122(), [TenantAccessVoter::ORGANIZATION_UNITS_ACCESS]),
        );
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, $tenantId->toRfc4122(), ['UNSUPPORTED_PERMISSION']));
    }

    private function createVoter(Connection $connection): TenantAccessVoter
    {
        $clock = new MockClock(new DateTimeImmutable('2027-01-02T10:00:00+00:00'));

        return new TenantAccessVoter(
            new TenantContextResolver($connection, $clock),
            new OrganizationUnitScopeResolver($connection, $clock),
        );
    }

    private function token(User $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', []);
    }
}
