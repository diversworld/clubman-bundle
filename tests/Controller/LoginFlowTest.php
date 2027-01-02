<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LoginFlowTest extends WebTestCase
{
    private const CLUB_ID = '123e4567-e89b-12d3-a456-426614174000';

    public function testHomepageRedirectsToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLoginPageIncludesTheDesignSystemStylesheet(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="stylesheet"][href*="/assets/styles/app-"]');
    }

    public function testPasswordOnlyUserCannotOpenTenantAdminShell(): void
    {
        $client = static::createClient();
        $dashboardPath = '/app/v/' . self::CLUB_ID . '/admin';

        $client->request('GET', $dashboardPath);
        self::assertResponseRedirects('/login');

        $loginPage = $client->followRedirect();
        $form = $loginPage->selectButton('Anmelden')->form();
        $client->submit($form, [
            '_username' => 'test-admin',
            '_password' => 'test-only-password',
        ]);

        self::assertResponseRedirects($dashboardPath);
        $client->followRedirect();
        self::assertResponseStatusCodeSame(403);
    }

    public function testWrongPasswordDoesNotAuthenticate(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');
        $form = $client->getCrawler()->selectButton('Anmelden')->form();

        $client->submit($form, [
            '_username' => 'test-admin',
            '_password' => 'incorrect-password',
        ]);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertSelectorExists('[role="alert"]');
    }

    public function testLogoutRevokesTheTestSession(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');
        $form = $client->getCrawler()->selectButton('Anmelden')->form();
        $client->submit($form, [
            '_username' => 'test-admin',
            '_password' => 'test-only-password',
        ]);
        $client->followRedirect();

        $client->request('GET', '/login');
        $logoutToken = $client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/logout', ['_csrf_token' => $logoutToken]);

        self::assertResponseRedirects('/login');
        $client->request('GET', '/app/v/' . self::CLUB_ID . '/admin');
        self::assertResponseRedirects('/login');
    }
}
