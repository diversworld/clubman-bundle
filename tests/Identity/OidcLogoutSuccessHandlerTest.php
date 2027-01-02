<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use App\Identity\Infrastructure\Security\OidcLogoutSuccessHandler;
use App\Identity\Infrastructure\Security\OidcProviderClient;
use App\Identity\Infrastructure\Session\OidcApplicationSessionRegistry;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Http\Event\LogoutEvent;

#[CoversClass(OidcLogoutSuccessHandler::class)]
#[CoversClass(OidcApplicationSessionRegistry::class)]
final class OidcLogoutSuccessHandlerTest extends TestCase
{
    public function testLogoutRevokesCurrentBindingBeforeRedirectingToProvider(): void
    {
        $issuer = 'https://clubman.example.auth0.com/';
        $subject = 'auth0|synthetic-user';
        $providerSessionId = 'synthetic-provider-session';
        $sessionBinding = str_repeat('b', 32);
        $user = (new User($issuer, $subject))
            ->withProviderSessionId($providerSessionId)
            ->withSessionBinding($sessionBinding);
        $calls = [];
        $clock = new MockClock(new DateTimeImmutable('2027-01-01T12:00:00+00:00'));
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'begin';
        });
        $connection->expects(self::once())->method('fetchAssociative')->willReturnCallback(
            static function (string $sql, array $parameters) use ($issuer, $subject, $user, &$calls): array {
                self::assertStringContainsString('FOR UPDATE', $sql);
                self::assertSame($user->getId()->toBinary(), $parameters['id']);
                $calls[] = 'identity-lock';

                return ['issuer' => $issuer, 'subject' => $subject];
            },
        );
        $connection->expects(self::once())->method('executeStatement')->willReturnCallback(
            static function (string $sql, array $parameters) use ($clock, $issuer, $providerSessionId, $sessionBinding, $user, &$calls): int {
                self::assertStringContainsString('UPDATE identity_account_oidc_session', $sql);
                self::assertStringContainsString('session_binding = :session_binding', $sql);
                self::assertSame($user->getId()->toBinary(), $parameters['account_id']);
                self::assertSame($issuer, $parameters['issuer']);
                self::assertSame($providerSessionId, $parameters['provider_sid']);
                self::assertSame($sessionBinding, $parameters['session_binding']);
                self::assertSame('2027-01-01 12:00:00.000000', $parameters['revoked_at']);
                $calls[] = 'binding-revoked';

                return 1;
            },
        );
        $connection->expects(self::once())->method('commit')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'commit';
        });
        $provider = $this->createMock(OidcProviderClient::class);
        $provider->expects(self::once())->method('createLogoutUri')->with($providerSessionId)->willReturnCallback(
            static function () use (&$calls): string {
                $calls[] = 'provider-logout';

                return 'https://idp.example/logout';
            },
        );
        $logger = $this->createMock(LoggerInterface::class);
        $handler = $this->createHandler($connection, $provider, $logger, $clock);
        $event = $this->createLogoutEvent($user);

        $handler->onLogout($event);

        self::assertSame('https://idp.example/logout', $event->getResponse()?->headers->get('Location'));
        self::assertSame(['begin', 'identity-lock', 'binding-revoked', 'commit', 'provider-logout'], $calls);
    }

    public function testLogoutWithoutSessionBindingDoesNotWriteToDatabase(): void
    {
        $user = (new User('https://clubman.example.auth0.com/', 'auth0|synthetic-user'))
            ->withProviderSessionId('synthetic-provider-session');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('beginTransaction');
        $provider = $this->createMock(OidcProviderClient::class);
        $provider->expects(self::once())
            ->method('createLogoutUri')
            ->with('synthetic-provider-session')
            ->willReturn('https://idp.example/logout');
        $handler = $this->createHandler($connection, $provider, $this->createMock(LoggerInterface::class));
        $event = $this->createLogoutEvent($user);

        $handler->onLogout($event);

        self::assertSame('https://idp.example/logout', $event->getResponse()?->headers->get('Location'));
    }

    public function testDatabaseFailureFallsBackWithoutCallingProvider(): void
    {
        $user = (new User('https://clubman.example.auth0.com/', 'auth0|synthetic-user'))
            ->withProviderSessionId('synthetic-provider-session')
            ->withSessionBinding(str_repeat('b', 32));
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('beginTransaction')
            ->willThrowException(new RuntimeException('synthetic database failure'));
        $provider = $this->createMock(OidcProviderClient::class);
        $provider->expects(self::never())->method('createLogoutUri');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with('OIDC logout could not be completed.', ['exception' => RuntimeException::class]);
        $handler = $this->createHandler($connection, $provider, $logger);
        $event = $this->createLogoutEvent($user);

        $handler->onLogout($event);

        self::assertSame('/login', $event->getResponse()?->headers->get('Location'));
    }

    public function testProviderFailureFallsBackAfterLocalBindingWasRevoked(): void
    {
        $issuer = 'https://clubman.example.auth0.com/';
        $subject = 'auth0|synthetic-user';
        $providerSessionId = 'synthetic-provider-session';
        $user = (new User($issuer, $subject))
            ->withProviderSessionId($providerSessionId)
            ->withSessionBinding(str_repeat('c', 32));
        $calls = [];
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('fetchAssociative')->willReturn(['issuer' => $issuer, 'subject' => $subject]);
        $connection->expects(self::once())->method('executeStatement')->willReturnCallback(static function () use (&$calls): int {
            $calls[] = 'binding-revoked';

            return 1;
        });
        $connection->expects(self::once())->method('commit');
        $provider = $this->createMock(OidcProviderClient::class);
        $provider->expects(self::once())->method('createLogoutUri')->willReturnCallback(
            static function () use (&$calls): never {
                $calls[] = 'provider-failed';
                throw new RuntimeException('synthetic provider failure');
            },
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $handler = $this->createHandler($connection, $provider, $logger);
        $event = $this->createLogoutEvent($user);

        $handler->onLogout($event);

        self::assertSame('/login', $event->getResponse()?->headers->get('Location'));
        self::assertSame(['binding-revoked', 'provider-failed'], $calls);
    }

    private function createHandler(
        Connection         $connection,
        OidcProviderClient $provider,
        LoggerInterface    $logger,
        ?MockClock         $clock = null,
    ): OidcLogoutSuccessHandler
    {
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->with('app_login')->willReturn('/login');

        return new OidcLogoutSuccessHandler(
            new OidcConfiguration(
                true,
                'https://clubman.example.auth0.com/',
                'synthetic-client',
                'synthetic-secret',
                'https://clubman.example/login/oidc/callback',
                'https://clubman.example/login',
                'client_secret_basic',
            ),
            $provider,
            new OidcApplicationSessionRegistry($connection, $clock ?? new MockClock(), 'synthetic-binding-key'),
            $urlGenerator,
            $logger,
        );
    }

    private function createLogoutEvent(?User $user): LogoutEvent
    {
        $token = $user === null ? null : new UsernamePasswordToken($user, 'main', $user->getRoles());

        return new LogoutEvent(Request::create('/logout'), $token);
    }
}
