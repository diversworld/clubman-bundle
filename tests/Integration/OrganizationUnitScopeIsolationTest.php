<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\OrganizationUnitScopeTestData;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use UnexpectedValueException;

final class OrganizationUnitScopeIsolationTest extends KernelTestCase
{
    public function testTrainerScopeCannotReferenceAnOrganizationUnitInAnotherTenant(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $adminA = TenantTestData::createIdentity($connection);
            $tenantA = TenantTestData::createClub($connection, $adminA, 'Scope FK tenant A');
            $adminB = TenantTestData::createIdentity($connection);
            $tenantB = TenantTestData::createClub($connection, $adminB, 'Scope FK tenant B');
            $trainer = TenantTestData::createIdentity($connection);
            OrganizationUnitScopeTestData::createMembership($connection, $trainer, $tenantA);
            OrganizationUnitScopeTestData::createTrainerRole($connection, $trainer, $tenantA);
            $unitB = OrganizationUnitScopeTestData::createUnit($connection, $tenantB, 'Foreign unit');

            $this->expectException(ForeignKeyConstraintViolationException::class);
            OrganizationUnitScopeTestData::createTrainerScope($connection, $trainer, $tenantA, $unitB);
        } finally {
            $connection->rollBack();
        }
    }
}
