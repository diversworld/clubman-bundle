<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminDashboardAccessTest extends WebTestCase
{
    private const CLUB_ID = '123e4567-e89b-12d3-a456-426614174000';

    public function testAnonymousUserCannotOpenDashboard(): void
    {
        $client = static::createClient();
        $client->request('GET', '/app/v/'.self::CLUB_ID.'/admin');

        self::assertResponseRedirects('/login');
    }

    public function testAdminCanOpenDashboard(): void
    {
        $client = static::createClient();
        $provider = static::getContainer()->get('security.user.provider.concrete.users_in_memory');
        $client->loginUser($provider->loadUserByIdentifier('test-admin'));

        $client->request('GET', '/app/v/'.self::CLUB_ID.'/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Vereinsübersicht');
        self::assertSelectorExists('a[href="/app/v/'.self::CLUB_ID.'/admin"]');
    }
}