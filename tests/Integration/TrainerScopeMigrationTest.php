<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\Support\OrganizationUnitScopeTestData;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Exception\IrreversibleMigration;
use DoctrineMigrations\Version20261230152900;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use UnexpectedValueException;

final class TrainerScopeMigrationTest extends KernelTestCase
{
    public function testDownRejectsExistingTrainerRolesWithoutQueuingDdl(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261230152900.php';

        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection has an unexpected type.');
        }

        $connection->beginTransaction();
        try {
            $user = TenantTestData::createIdentity($connection);
            $tenant = TenantTestData::createClub($connection, $user, 'Synthetic trainer migration test');
            OrganizationUnitScopeTestData::createTrainerRole($connection, $user, $tenant);
            $migration = new Version20261230152900($connection, new NullLogger());

            try {
                $migration->down(new Schema());
                self::fail('A trainer role must prevent reverting the migration.');
            } catch (IrreversibleMigration $exception) {
                self::assertStringContainsString('Trainer roles exist', $exception->getMessage());
                self::assertSame([], $migration->getSql());
            }
        } finally {
            $connection->rollBack();
        }
    }
}