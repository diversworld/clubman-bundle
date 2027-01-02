<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Session\OidcApplicationSessionRegistry;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;

#[CoversClass(OidcApplicationSessionRegistry::class)]
final class OidcApplicationSessionRegistryTest extends TestCase
{
    public function testDuplicateBindingCannotClearRevocationAndRollsBack(): void
    {
        $issuer = 'https://clubman.example.auth0.com/';
        $subject = 'auth0|synthetic-user';
        $providerSessionId = 'synthetic-provider-session';
        $applicationSessionId = 'synthetic-application-session';
        $user = new User($issuer, $subject);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('fetchAssociative')->willReturn([
            'status' => User::STATUS_ACTIVE,
            'issuer' => $issuer,
            'subject' => $subject,
        ]);
        $connection->expects(self::once())->method('fetchOne')->willReturn(false);
        $connection->expects(self::once())->method('executeStatement')->willReturnCallback(
            static function (string $sql): never {
                self::assertStringNotContainsString('ON DUPLICATE KEY UPDATE', $sql);

                throw new RuntimeException('Synthetic duplicate session binding.');
            },
        );
        $connection->expects(self::once())->method('isTransactionActive')->willReturn(true);
        $connection->expects(self::once())->method('rollBack');
        $connection->expects(self::never())->method('commit');

        $registry = new OidcApplicationSessionRegistry(
            $connection,
            new MockClock(new DateTimeImmutable('2027-01-01T12:00:00+00:00')),
            'synthetic-session-binding-key',
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Synthetic duplicate session binding.');
        $registry->register($user->getId(), $issuer, $subject, $providerSessionId, $applicationSessionId);
    }
}