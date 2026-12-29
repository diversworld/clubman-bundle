<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use UnexpectedValueException;

final class TenantIsolationMigrationTest extends KernelTestCase
{
    public function testOrganisationParentCannotCrossTenantBoundary(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $timestamp = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
            $tenantA = random_bytes(16);
            $tenantB = random_bytes(16);
            $parentId = random_bytes(16);

            $connection->insert('tenant', [
                'id' => $tenantA,
                'slug' => 'test-a-'.bin2hex(random_bytes(6)),
                'name' => 'Test Verein A',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
            $connection->insert('tenant', [
                'id' => $tenantB,
                'slug' => 'test-b-'.bin2hex(random_bytes(6)),
                'name' => 'Test Verein B',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
            $connection->insert('organization_unit', [
                'id' => $parentId,
                'tenant_id' => $tenantB,
                'name' => 'Abteilung B',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $this->expectException(ForeignKeyConstraintViolationException::class);
            $connection->insert('organization_unit', [
                'id' => random_bytes(16),
                'tenant_id' => $tenantA,
                'parent_id' => $parentId,
                'name' => 'Ungültige Querreferenz',
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        } finally {
            $connection->rollBack();
        }
    }
}
