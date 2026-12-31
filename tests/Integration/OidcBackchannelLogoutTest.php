<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Identity\Application\OidcBackchannelLogoutService;
use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\IdentityAccountUserProvider;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use App\Identity\Infrastructure\Security\OidcLogoutTokenPolicy;
use App\Identity\Infrastructure\Security\OidcProviderClient;
use App\Identity\Infrastructure\Session\OidcApplicationSessionRegistry;
use App\Tests\Support\TenantTestData;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use UnexpectedValueException;

final class OidcBackchannelLogoutTest extends KernelTestCase
{
    private const string ISSUER = 'https://clubman.example.auth0.com/';
    private const string CLIENT_ID = 'clubman-client';
    private const string SUBJECT = 'auth0|synthetic-subject';

    public function testLogoutTokenRevokesSessionsAtomicallyAndCannotBeReplayed(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $otherUser = TenantTestData::createIdentity($connection);
            $connection->executeStatement(
                'UPDATE identity_account SET issuer = ?, subject = ? WHERE id = ?',
                [self::ISSUER, self::SUBJECT, $user->getId()->toBinary()],
            );
            $connection->executeStatement(
                'UPDATE identity_account SET issuer = ?, subject = ? WHERE id = ?',
                [self::ISSUER, 'auth0|different-user', $otherUser->getId()->toBinary()],
            );
            $provider = self::getContainer()->get(IdentityAccountUserProvider::class);
            if (!$provider instanceof IdentityAccountUserProvider) {
                throw new UnexpectedValueException('The identity account provider has an unexpected type.');
            }
            $clock = new MockClock(new DateTimeImmutable('@1798747200'));
            $registry = new OidcApplicationSessionRegistry($connection, $clock, 'synthetic-session-binding-key');
            $firstBinding = $registry->register($user->getId(), self::ISSUER, self::SUBJECT, 'sid-first', 'app-session-first');
            $secondBinding = $registry->register($user->getId(), self::ISSUER, self::SUBJECT, 'sid-second', 'app-session-second');
            $otherBinding = $registry->register($otherUser->getId(), self::ISSUER, 'auth0|different-user', 'sid-other', 'app-session-other');
            $oldSession = $provider->loadUserByIssuerAndSubject(self::ISSUER, self::SUBJECT)
                ->withProviderSessionId('sid-first')
                ->withSessionBinding($firstBinding);
            $secondSession = $provider->loadUserByIssuerAndSubject(self::ISSUER, self::SUBJECT)
                ->withProviderSessionId('sid-second')
                ->withSessionBinding($secondBinding);
            $otherSession = $provider->loadUserByIssuerAndSubject(self::ISSUER, 'auth0|different-user')
                ->withProviderSessionId('sid-other')
                ->withSessionBinding($otherBinding);
            $claims = $this->validClaims();
            $service = $this->createLogoutService($connection, $claims, $clock);

            self::assertTrue($service->process('synthetic-signed-logout-token'));
            self::assertSame(1, (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM identity_account_oidc_session WHERE account_id = ? AND revoked_at IS NOT NULL',
                [$user->getId()->toBinary()],
            ));
            self::assertSame(1, (int) $connection->fetchOne(
                'SELECT session_version FROM identity_account WHERE id = ?',
                [$user->getId()->toBinary()],
            ));
            self::assertSame(1, (int) $connection->fetchOne(
                'SELECT session_version FROM identity_account WHERE id = ?',
                [$otherUser->getId()->toBinary()],
            ));

            try {
                $provider->refreshUser($oldSession);
                self::fail('The provider logout must invalidate the previous application session.');
            } catch (UserNotFoundException) {
                self::assertInstanceOf(User::class, $provider->refreshUser($secondSession));
                self::assertInstanceOf(User::class, $provider->refreshUser($otherSession));
            }

            self::assertFalse($service->process('synthetic-signed-logout-token'));
            self::assertSame(1, (int) $connection->fetchOne(
                'SELECT COUNT(*) FROM identity_account_oidc_session WHERE account_id = ? AND revoked_at IS NOT NULL',
                [$user->getId()->toBinary()],
            ));
            self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM oidc_logout_token_jti'));
            try {
                $registry->register($user->getId(), self::ISSUER, self::SUBJECT, 'sid-first', 'late-app-session');
                self::fail('A provider session that already logged out must not be registered again.');
            } catch (\LogicException) {
                self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM oidc_logout_token_jti'));
            }
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }
    }

    public function testLogoutWaitsForIdentitySessionRegistrationLock(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection has an unexpected type.');
        }

        $concurrentConnection = DriverManager::getConnection($connection->getParams(), $connection->getConfiguration());
        $user = TenantTestData::createIdentity($connection);
        $issuer = self::ISSUER;
        $subject = 'auth0|lock-test-' . bin2hex(random_bytes(8));
        $sessionId = 'sid-lock-' . bin2hex(random_bytes(8));
        $jti = 'logout-lock-' . bin2hex(random_bytes(8));
        $connection->executeStatement(
            'UPDATE identity_account SET issuer = ?, subject = ? WHERE id = ?',
            [$issuer, $subject, $user->getId()->toBinary()],
        );

        try {
            $connection->beginTransaction();
            $connection->fetchAssociative(
                'SELECT id FROM identity_account WHERE id = ? FOR UPDATE',
                [$user->getId()->toBinary()],
            );
            $concurrentConnection->executeStatement('SET SESSION innodb_lock_wait_timeout = 1');
            $service = $this->createLogoutService($concurrentConnection, [
                ...$this->validClaims(),
                'sub' => $subject,
                'sid' => $sessionId,
                'jti' => $jti,
            ], new MockClock(new DateTimeImmutable('@1798747200')));

            try {
                $service->process('synthetic-signed-logout-token');
                self::fail('Back-channel logout must serialize with OIDC session registration on the identity row.');
            } catch (LockWaitTimeoutException) {
                self::assertFalse($concurrentConnection->isTransactionActive());
            }
            $connection->commit();

            self::assertFalse($service->process('synthetic-signed-logout-token'));
            $registry = new OidcApplicationSessionRegistry($connection, new MockClock(new DateTimeImmutable('@1798747200')), 'synthetic-session-binding-key');
            try {
                $registry->register($user->getId(), $issuer, $subject, $sessionId, 'late-session-' . bin2hex(random_bytes(8)));
                self::fail('A session must not register after its provider logout has been accepted.');
            } catch (\LogicException) {
                self::assertSame(1, (int) $connection->fetchOne(
                    'SELECT COUNT(*) FROM oidc_logout_token_jti WHERE issuer = ? AND jti = ?',
                    [$issuer, $jti],
                ));
            }
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if ($concurrentConnection->isTransactionActive()) {
                $concurrentConnection->rollBack();
            }
            $connection->delete('oidc_logout_token_jti', ['issuer' => $issuer, 'jti' => $jti]);
            $connection->delete('identity_account', ['id' => $user->getId()->toBinary()]);
            $concurrentConnection->close();
        }
    }

    /** @param array<string, mixed> $claims */
    private function createLogoutService(Connection $connection, array $claims, MockClock $clock): OidcBackchannelLogoutService
    {
        $provider = new class($claims) implements OidcProviderClient {
            /** @param array<string, mixed> $claims */
            public function __construct(private array $claims)
            {
            }

            public function createAuthorizationUri(array $parameters): string
            {
                throw new \LogicException('Not used in this test.');
            }

            public function exchangeAuthorizationCode(array $parameters, array $authSession): array
            {
                throw new \LogicException('Not used in this test.');
            }

            public function verifyBackchannelLogoutToken(string $logoutToken): array
            {
                return $this->claims;
            }

            public function createLogoutUri(?string $logoutHint = null): ?string
            {
                return null;
            }
        };

        return new OidcBackchannelLogoutService(
            $connection,
            new OidcConfiguration(
                true,
                self::ISSUER,
                self::CLIENT_ID,
                'synthetic-secret',
                'https://clubman.example/login/oidc/callback',
                'https://clubman.example/login',
                'client_secret_basic',
            ),
            $provider,
            new OidcLogoutTokenPolicy(self::ISSUER, self::CLIENT_ID, $clock),
            $clock,
        );
    }

    /** @return array<string, mixed> */
    private function validClaims(): array
    {
        return [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => self::SUBJECT,
            'sid' => 'sid-first',
            'jti' => 'synthetic-logout-jti',
            'iat' => 1798747200,
            'exp' => 1798747500,
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => []],
        ];
    }
}
