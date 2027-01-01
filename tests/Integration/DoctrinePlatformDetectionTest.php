<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;
use UnexpectedValueException;

final class DoctrinePlatformDetectionTest extends KernelTestCase
{
    public function testDoctrineDoesNotPinTheApplicationToMariaDb(): void
    {
        $configuration = Yaml::parseFile(dirname(__DIR__, 2).'/config/packages/doctrine.yaml');

        self::assertArrayNotHasKey('server_version', $configuration['doctrine']['dbal']);
    }

    public function testPerconaMySqlEightVersionSelectsTheMySql80PlatformWithoutConnecting(): void
    {
        $parameters = (new DsnParser(['mysql' => 'pdo_mysql']))->parse(
            'mysql://example:example@localhost/test?serverVersion=8.0.26-16&charset=utf8mb4',
        );
        $connection = DriverManager::getConnection($parameters);

        self::assertInstanceOf(MySQL80Platform::class, $connection->getDatabasePlatform());
    }

    public function testDdevConnectionDetectsItsMariaDbPlatformFromTheServer(): void
    {
        $url = $_SERVER['MARIADB_TEST_URL'] ?? $_ENV['MARIADB_TEST_URL'] ?? getenv('MARIADB_TEST_URL');
        if (!is_string($url) || $url === '') {
            throw new UnexpectedValueException('MARIADB_TEST_URL must identify the isolated test database.');
        }

        $parameters = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($url);
        unset($parameters['serverVersion']);
        $detectedConnection = DriverManager::getConnection($parameters);

        try {
            self::assertStringContainsString('mariadb', strtolower((string) $detectedConnection->fetchOne('SELECT VERSION()')));
            self::assertSame('test', $detectedConnection->fetchOne('SELECT DATABASE()'));
            self::assertInstanceOf(MariaDBPlatform::class, $detectedConnection->getDatabasePlatform());
        } finally {
            $detectedConnection->close();
        }
    }
}
