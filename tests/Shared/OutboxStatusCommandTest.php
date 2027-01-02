<?php

declare(strict_types=1);

namespace App\Tests\Shared;

use App\Shared\Outbox\Infrastructure\Console\OutboxStatusCommand;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class OutboxStatusCommandTest extends TestCase
{
    public function testJsonOutputIsMachineReadableAndHealthy(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllKeyValue')->willReturn([
            'pending' => '2',
            'processing' => '1',
            'completed' => '4',
            'failed' => '0',
        ]);
        $connection->expects(self::exactly(2))->method('fetchOne')->willReturnOnConsecutiveCalls('0', '0');
        $command = new OutboxStatusCommand($connection, new MockClock(new DateTimeImmutable('2027-01-02T10:00:00+00:00')));
        $tester = new CommandTester($command);

        self::assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));
        $result = json_decode(trim($tester->getDisplay()), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('ok', $result['status']);
        self::assertSame('2027-01-02T10:00:00.000000Z', $result['checkedAt']);
        self::assertSame(['pending' => 2, 'processing' => 1, 'completed' => 4, 'failed' => 0], $result['jobs']);
        self::assertSame(0, $result['expiredLeases']);
        self::assertSame(0, $result['stalePending']);
    }

    public function testJsonOutputMarksQueueHealthProblemsAsDegraded(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllKeyValue')->willReturn([
            'pending' => 0,
            'processing' => 1,
            'completed' => 0,
            'failed' => 1,
        ]);
        $connection->expects(self::exactly(2))->method('fetchOne')->willReturnOnConsecutiveCalls('1', '0');
        $command = new OutboxStatusCommand($connection, new MockClock(new DateTimeImmutable('2027-01-02T10:00:00+00:00')));
        $tester = new CommandTester($command);

        self::assertSame(Command::FAILURE, $tester->execute(['--format' => 'json']));
        $result = json_decode(trim($tester->getDisplay()), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('degraded', $result['status']);
        self::assertSame(1, $result['jobs']['failed']);
        self::assertSame(1, $result['expiredLeases']);
    }

    public function testJsonOutputDoesNotExposeDatabaseDetailsWhenUnavailable(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('fetchAllKeyValue')
            ->willThrowException(new class ('synthetic secret-bearing database detail') extends \RuntimeException implements \Doctrine\DBAL\Exception {});
        $command = new OutboxStatusCommand($connection, new MockClock(new DateTimeImmutable('2027-01-02T10:00:00+00:00')));
        $tester = new CommandTester($command);

        self::assertSame(Command::FAILURE, $tester->execute(['--format' => 'json']));
        $result = json_decode(trim($tester->getDisplay()), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('degraded', $result['status']);
        self::assertSame('2027-01-02T10:00:00.000000Z', $result['checkedAt']);
        self::assertSame('database_unavailable', $result['error']);
        self::assertStringNotContainsString('secret-bearing', $tester->getDisplay());
    }
}
