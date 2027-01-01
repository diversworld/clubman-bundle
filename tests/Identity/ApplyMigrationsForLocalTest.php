<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class ApplyMigrationsForLocalTest extends KernelTestCase
{
    public function testApplyPendingMigrationsToIsolatedTestDatabase(): void
    {
        $kernel = self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        $expectedSchema = $_SERVER['EXPECTED_TEST_SCHEMA'] ?? $_ENV['EXPECTED_TEST_SCHEMA'] ?? 'test';

        self::assertSame($expectedSchema, $connection->fetchOne('SELECT DATABASE()'));

        $application = new Application($kernel);
        $command = $application->find('doctrine:migrations:migrate');
        $tester = new CommandTester($command);
        $exitCode = $tester->execute(['--no-interaction' => true]);

        self::assertSame(0, $exitCode, $tester->getDisplay());
    }
}