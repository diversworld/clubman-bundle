<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use UnexpectedValueException;

final class AdminDashboardAccessTest extends WebTestCase
{
    private const CLUB_ID = '123e4567-e89b-12d3-a456-426614174000';

    public function testAnonymousUserCannotOpenDashboard(): void
    {
        $client = static::createClient();
        $client->request('GET', '/app/v/' . self::CLUB_ID . '/admin');

        self::assertResponseRedirects('/login');
    }

    public function testAnonymousUserCannotOpenOrganizationUnitsPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/app/v/' . self::CLUB_ID . '/organization-units');

        self::assertResponseRedirects('/login');
    }

    public function testAdminCanOpenDashboard(): void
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
            $tenantId = TenantTestData::createClub($connection, $user, 'Testverein Admin');
            $client->loginUser($user);

            $client->request('GET', '/app/v/' . $tenantId->toRfc4122() . '/admin');

            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'Vereinsübersicht');
            self::assertSelectorTextContains('.dashboard-hero', 'Testverein Admin');
            self::assertSelectorExists('link[rel="stylesheet"][href*="styles/app"]');
            self::assertSelectorExists('.dashboard-grid[aria-label="Vereinsstatus"]');
            self::assertSelectorExists('a[href="/app/v/' . $tenantId->toRfc4122() . '/admin"]');
        } finally {
            $connection->rollBack();
        }
    }

    public function testAdminWithoutClubMembershipCannotOpenDashboard(): void
    {
        $client = static::createClient();
        $provider = static::getContainer()->get('security.user.provider.concrete.users_in_memory');
        $client->loginUser($provider->loadUserByIdentifier('test-admin'));

        $client->request('GET', '/app/v/' . self::CLUB_ID . '/admin');

        self::assertResponseStatusCodeSame(403);
    }
}
