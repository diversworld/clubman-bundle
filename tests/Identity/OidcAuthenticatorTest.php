<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\IdentityAccountUserProvider;
use App\Identity\Infrastructure\Security\OidcAuthorizationFlow;
use App\Identity\Infrastructure\Security\OidcAuthenticator;
use App\Identity\Infrastructure\Security\OidcClaimsPolicy;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use App\Identity\Infrastructure\Security\OidcProviderClient;
use App\Identity\Infrastructure\Session\OidcApplicationSessionRegistry;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

#[CoversClass(OidcAuthenticator::class)]
final class OidcAuthenticatorTest extends TestCase
{
    public function testRegistrationFailureClearsAuthenticatedToken(): void
    {
        $issuer = 'https://clubman.example.auth0.com/';
        $clientId = 'clubman-client';
        $configuration = new OidcConfiguration(
            true,
            $issuer,
            $clientId,
            'synthetic-secret',
            'https://clubman.example/login/oidc/callback',
            'https://clubman.example/login',
            'client_secret_basic',
        );
        $clock = new MockClock(new DateTimeImmutable('2026-12-31T12:00:00+00:00'));
        $provider = new class implements OidcProviderClient {
            public function createAuthorizationUri(array $parameters): string
            {
                return 'https://idp.example/authorize';
            }

            public function exchangeAuthorizationCode(array $parameters, array $authSession): array
            {
                return [];
            }

            public function verifyBackchannelLogoutToken(string $logoutToken): array
            {
                return [];
            }

            public function createLogoutUri(?string $logoutHint = null): ?string
            {
                return null;
            }
        };
        $flow = new OidcAuthorizationFlow(
            $configuration,
            $provider,
            new OidcClaimsPolicy($issuer, $clientId, $clock),
            $clock,
        );
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())
            ->method('beginTransaction')
            ->willThrowException(new RuntimeException('synthetic database failure'));
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/login?error=oidc');
        $tokenStorage = new TokenStorage();
        $authenticator = new OidcAuthenticator(
            $flow,
            $configuration,
            new IdentityAccountUserProvider($connection),
            new OidcApplicationSessionRegistry($connection, $clock, 'synthetic-binding-key'),
            $tokenStorage,
            $urlGenerator,
        );
        $user = (new User($issuer, 'auth0|synthetic-user'))->withProviderSessionId('synthetic-provider-session');
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        $tokenStorage->setToken($token);
        $request = Request::create('/login/oidc/callback');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->getSession()->start();

        $response = $authenticator->onAuthenticationSuccess($request, $token, 'main');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertNull($tokenStorage->getToken());
    }
}
