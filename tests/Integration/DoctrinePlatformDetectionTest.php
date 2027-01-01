<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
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
        $connection = DriverManager::getConnection([
            'driver' => 'pdo_mysql',
            'serverVersion' => '8.0.26-16',
        ]);

        self::assertInstanceOf(MySQL80Platform::class, $connection->getDatabasePlatform());
    }

    public function testDdevConnectionDetectsItsMariaDbPlatformFromTheServer(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection has an unexpected type.');
        }

        self::assertStringContainsString('mariadb', strtolower((string) $connection->fetchOne('SELECT VERSION()')));
        self::assertInstanceOf(MariaDBPlatform::class, $connection->getDatabasePlatform());
    }
}
