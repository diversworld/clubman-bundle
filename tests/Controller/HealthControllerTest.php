<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\HealthController;
use Doctrine\DBAL\Connection;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthControllerTest extends WebTestCase
{
    public function testLivenessDoesNotDependOnTheDatabase(): void
    {
        $client = self::createClient();
        $client->request('GET', '/health/live');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"status":"ok"}',
            (string) $client->getResponse()->getContent(),
        );
    }

    public function testReadinessChecksTheMariaDbConnection(): void
    {
        $client = self::createClient();
        $client->request('GET', '/health/ready');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"status":"ready"}',
            (string) $client->getResponse()->getContent(),
        );
    }

    public function testReadinessDoesNotExposeDatabaseErrors(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('executeQuery')
            ->with('SELECT 1')
            ->willThrowException(new RuntimeException('Database details must not be exposed.'));

        $controller = new HealthController();
        $response = $controller->ready($connection);

        self::assertSame(503, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString(
            '{"status":"unavailable"}',
            (string) $response->getContent(),
        );
    }
}
