<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Identity\Application\IdentityAccountStatusService;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use UnexpectedValueException;

final class TenantSettingsAccessTest extends WebTestCase
{
    public function testAnonymousSettingsRequestReturnsJsonUnauthorized(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/v1/clubs/123e4567-e89b-12d3-a456-426614174000/settings');

        self::assertResponseStatusCodeSame(401);
        self::assertSame(['error' => 'authentication_required'], json_decode((string)$client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function testTenantAdminCanOpenOwnDashboardAndSettingsOnly(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $connection = static::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $userA = TenantTestData::createIdentity($connection);
            $tenantA = TenantTestData::createClub($connection, $userA, 'Verein A', currency: 'EUR');
            $userB = TenantTestData::createIdentity($connection);
            $tenantB = TenantTestData::createClub($connection, $userB, 'Verein B', currency: 'USD');
            $client->loginUser($userA);

            $client->request('GET', '/app');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('a.workspace-card[data-turbo="false"]');
            self::assertSelectorExists('form.workspace-actions[data-turbo="false"]');

            $client->request('GET', '/api/v1/clubs/' . $tenantA->toRfc4122() . '/settings');
            self::assertResponseIsSuccessful();
            $responseBody = $client->getResponse()->getContent();
            self::assertIsString($responseBody);
            $settings = json_decode($responseBody, true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($tenantA->toRfc4122(), $settings['tenant']['id']);
            self::assertSame('Verein A', $settings['tenant']['name']);
            self::assertSame('EUR', $settings['settings']['currency']);
            self::assertStringNotContainsString('Verein B', $responseBody);

            $client->request('GET', '/api/v1/clubs/' . $tenantB->toRfc4122() . '/settings');
            self::assertResponseStatusCodeSame(403);
            self::assertSame(['error' => 'access_denied'], json_decode((string)$client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR));

            $client->request('GET', '/app/v/' . $tenantA->toRfc4122() . '/admin');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'Vereinsübersicht');
            self::assertSelectorExists('link[rel="stylesheet"][href*="/bundles/easyadmin/app."]');

            $client->request('GET', '/app/v/' . $tenantB->toRfc4122() . '/admin');
            self::assertResponseStatusCodeSame(403);
        } finally {
            $connection->rollBack();
        }
    }

    public function testMembershipRevocationAndRoleExpiryApplyOnTheNextRequest(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $connection = static::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $tenantId = TenantTestData::createClub($connection, $user, 'Widerrufstest');
            $apiPath = '/api/v1/clubs/' . $tenantId->toRfc4122() . '/settings';
            $dashboardPath = '/app/v/' . $tenantId->toRfc4122() . '/admin';
            $client->loginUser($user);

            $client->request('GET', $apiPath);
            self::assertResponseIsSuccessful();
            $client->request('GET', $dashboardPath);
            self::assertResponseIsSuccessful();

            $connection->update('tenant_account', ['status' => 'revoked'], [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $user->getId()->toBinary(),
            ]);

            $client->request('GET', $apiPath);
            self::assertResponseStatusCodeSame(403);
            $client->request('GET', $dashboardPath);
            self::assertResponseStatusCodeSame(403);

            $connection->update('tenant_account', ['status' => 'active'], [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $user->getId()->toBinary(),
            ]);
            $client->request('GET', $apiPath);
            self::assertResponseIsSuccessful();
            $client->request('GET', $dashboardPath);
            self::assertResponseIsSuccessful();

            $connection->update('tenant_account_role', [
                'valid_from' => '2000-01-01',
                'valid_to' => '2000-12-31',
            ], [
                'tenant_id' => $tenantId->toBinary(),
                'account_id' => $user->getId()->toBinary(),
                'role_code' => 'club_admin',
            ]);

            $client->request('GET', $apiPath);
            self::assertResponseStatusCodeSame(403);
            $client->request('GET', $dashboardPath);
            self::assertResponseStatusCodeSame(403);
        } finally {
            $connection->rollBack();
        }
    }

    public function testSuspendingIdentityInvalidatesTheExistingHttpSession(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $connection = static::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('An identity session service has an unexpected type.');
        }
        $statusService = new IdentityAccountStatusService($connection);

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $tenantId = TenantTestData::createClub($connection, $user, 'Identitätssperre');
            $path = '/api/v1/clubs/' . $tenantId->toRfc4122() . '/settings';
            $client->loginUser($user);

            $client->request('GET', $path);
            self::assertResponseIsSuccessful();

            $statusService->suspend($user->getId());
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(401);
        } finally {
            $connection->rollBack();
        }
    }
}
