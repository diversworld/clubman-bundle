<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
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

    public function testEasyAdminStylesheetIsInstalledInThePublicDirectory(): void
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);

        $bundleManifest = $projectDir . '/vendor/easycorp/easyadmin-bundle/public/manifest.json';
        self::assertFileExists($bundleManifest);
        $manifestContents = file_get_contents($bundleManifest);
        self::assertIsString($manifestContents);
        $manifest = json_decode($manifestContents, true);
        self::assertIsArray($manifest);
        self::assertArrayHasKey('app.css', $manifest);
        self::assertIsString($manifest['app.css']);
        self::assertFileExists($projectDir . '/public/bundles/easyadmin/' . $manifest['app.css']);
    }

    public function testLoginPageDoesNotExposePasswordOnlyFallback(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form.login-form input[name="_password"]');
        self::assertSelectorNotExists('form.login-form input[name="_second_factor"]');
    }

    public function testLogoutRevokesTheTestSession(): void
    {
        $client = static::createClient();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $user = TenantTestData::createIdentity($connection);
        $client->loginUser($user);

        $client->request('GET', '/login');
        self::assertSelectorExists('form[action="/logout"][data-turbo="false"]');
        $logoutToken = $client->getCrawler()->filter('input[name="_csrf_token"]')->attr('value');
        $client->request('POST', '/logout', ['_csrf_token' => $logoutToken]);

        self::assertResponseRedirects('/login');
        $client->request('GET', '/app/v/' . self::CLUB_ID . '/admin');
        self::assertResponseRedirects('/login');
    }
}
