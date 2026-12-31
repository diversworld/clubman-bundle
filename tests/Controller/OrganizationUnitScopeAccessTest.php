<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\OrganizationUnitScopeTestData;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use UnexpectedValueException;

final class OrganizationUnitScopeAccessTest extends WebTestCase
{
    public function testAnonymousOrganizationUnitRequestReturnsJsonUnauthorized(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/clubs/123e4567-e89b-12d3-a456-426614174000/organization-units');

        self::assertResponseStatusCodeSame(401);
        self::assertSame(
            ['error' => 'authentication_required'],
            json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function testTrainerCanOnlySeeCurrentOrganizationUnitScopesAndRevocationAppliesImmediately(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $connection = static::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $adminA = TenantTestData::createIdentity($connection);
            $tenantA = TenantTestData::createClub($connection, $adminA, 'Trainer tenant A');
            $adminB = TenantTestData::createIdentity($connection);
            $tenantB = TenantTestData::createClub($connection, $adminB, 'Trainer tenant B');
            $trainer = TenantTestData::createIdentity($connection);
            OrganizationUnitScopeTestData::createMembership($connection, $trainer, $tenantA);
            OrganizationUnitScopeTestData::createTrainerRole($connection, $trainer, $tenantA);

            $unitA = OrganizationUnitScopeTestData::createUnit($connection, $tenantA, 'Team A');
            OrganizationUnitScopeTestData::createUnit($connection, $tenantA, 'Team A other');
            OrganizationUnitScopeTestData::createUnit($connection, $tenantB, 'Team B');
            $scopeId = OrganizationUnitScopeTestData::createTrainerScope($connection, $trainer, $tenantA, $unitA);

            $client->loginUser($trainer);
            $pathA = '/api/v1/clubs/' . $tenantA->toRfc4122() . '/organization-units';
            $client->request('GET', $pathA);
            self::assertResponseIsSuccessful();
            $responseBody = $client->getResponse()->getContent();
            self::assertIsString($responseBody);
            $units = json_decode($responseBody, true, flags: JSON_THROW_ON_ERROR)['units'];
            self::assertCount(1, $units);
            self::assertSame('Team A', $units[0]['name']);
            self::assertStringNotContainsString('Team A other', $responseBody);
            self::assertStringNotContainsString('Team B', $responseBody);

            $client->request('GET', '/api/v1/clubs/' . $tenantB->toRfc4122() . '/organization-units');
            self::assertResponseStatusCodeSame(403);

            $connection->update('tenant_account_role_scope', [
                'valid_from' => '2000-01-01',
                'valid_to' => '2000-12-31',
            ], ['id' => $scopeId->toBinary()]);
            $client->request('GET', $pathA);
            self::assertResponseStatusCodeSame(403);

            $connection->update('tenant_account_role_scope', ['valid_to' => null], ['id' => $scopeId->toBinary()]);
            $connection->update('tenant_account', ['status' => 'revoked'], [
                'tenant_id' => $tenantA->toBinary(),
                'account_id' => $trainer->getId()->toBinary(),
            ]);
            $client->request('GET', $pathA);
            self::assertResponseStatusCodeSame(403);
        } finally {
            $connection->rollBack();
        }
    }
}
