<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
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

    public function testConfiguredTestConnectionDetectsItsPlatformFromTheServer(): void
    {
        $url = $_SERVER['MARIADB_TEST_URL'] ?? $_ENV['MARIADB_TEST_URL'] ?? getenv('MARIADB_TEST_URL');
        if (!is_string($url) || $url === '') {
            throw new UnexpectedValueException('MARIADB_TEST_URL must identify the isolated test database.');
        }

        $parameters = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($url);
        unset($parameters['serverVersion']);
        $detectedConnection = DriverManager::getConnection($parameters);

        try {
            $version = strtolower((string) $detectedConnection->fetchOne('SELECT VERSION()'));
            $serverComment = strtolower((string) $detectedConnection->fetchOne('SELECT @@version_comment'));
            $expectedSchema = $_SERVER['EXPECTED_TEST_SCHEMA'] ?? $_ENV['EXPECTED_TEST_SCHEMA'] ?? 'test';

            self::assertSame($expectedSchema, $detectedConnection->fetchOne('SELECT DATABASE()'));

            if (str_contains($version, 'mariadb')) {
                self::assertStringContainsString('mariadb', $serverComment);
                self::assertInstanceOf(MariaDBPlatform::class, $detectedConnection->getDatabasePlatform());
            } else {
                self::assertTrue(
                    str_contains($serverComment, 'mysql') || str_contains($serverComment, 'percona'),
                    'Expected a MySQL-compatible server.',
                );
                self::assertInstanceOf(AbstractMySQLPlatform::class, $detectedConnection->getDatabasePlatform());
            }
        } finally {
            $detectedConnection->close();
        }
    }
}
