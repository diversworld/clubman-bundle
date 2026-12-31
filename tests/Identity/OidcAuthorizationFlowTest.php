<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\OidcIdentity;
use App\Identity\Infrastructure\Security\OidcAuthorizationFlow;
use App\Identity\Infrastructure\Security\OidcClaimsPolicy;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use App\Identity\Infrastructure\Security\OidcProviderClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

#[CoversClass(OidcAuthorizationFlow::class)]
final class OidcAuthorizationFlowTest extends TestCase implements OidcProviderClient
{
    private const string ISSUER = 'https://clubman.example.auth0.com/';
    private const string CLIENT_ID = 'clubman-client';
    private const string SUBJECT = 'auth0|synthetic-user';

    /** @var array<string, string> */
    private array $authorizationParameters = [];

    /** @var array<string, string> */
    private array $callbackParameters = [];

    /** @var array<string, mixed> */
    private array $authSession = [];

    /** @var array<string, mixed> */
    private array $claims = [];

    private int $callbackCalls = 0;

    /** @throws \Exception */
    public function testCreatesS256AuthorizationRequestAndConsumesTheCallbackOnce(): void
    {
        $flow = $this->createFlow(new MockClock(new \DateTimeImmutable('2026-12-31T12:00:00+00:00')));
        $session = new Session(new MockArraySessionStorage());

        self::assertSame('https://idp.example/authorize', $flow->start($session));
        self::assertSame('S256', $this->authorizationParameters['code_challenge_method']);
        self::assertSame('code', $this->authorizationParameters['response_type']);
        self::assertSame('openid', $this->authorizationParameters['scope']);

        $request = $session->get('oidc.authorization_request');
        self::assertIsArray($request);
        self::assertSame(
            rtrim(strtr(base64_encode(hash('sha256', $request['code_verifier'], true)), '+/', '-_'), '='),
            $this->authorizationParameters['code_challenge'],
        );

        $callback = ['code' => 'authorization-code', 'state' => $this->authorizationParameters['state']];
        $identity = $flow->complete($session, $callback);
        self::assertInstanceOf(OidcIdentity::class, $identity);
        self::assertSame(self::SUBJECT, $identity->subject);
        self::assertSame('synthetic-provider-session', $identity->sessionId);
        self::assertSame('authorization-code', $this->callbackParameters['code']);
        self::assertSame($this->authorizationParameters['state'], $this->authSession['state']);
        self::assertSame($this->authorizationParameters['nonce'], $this->authSession['nonce']);
        self::assertNotSame('', $this->authSession['code_verifier']);
        self::assertNull($session->get('oidc.authorization_request'));

        try {
            $flow->complete($session, $callback);
            self::fail('An authorization callback must be one-time use.');
        } catch (AuthenticationException) {
            self::assertSame(1, $this->callbackCalls);
        }
    }

    /** @throws \Exception */
    public function testRejectsWrongStateBeforeExchangingTheAuthorizationCode(): void
    {
        $flow = $this->createFlow(new MockClock(new \DateTimeImmutable('2026-12-31T12:00:00+00:00')));
        $session = new Session(new MockArraySessionStorage());
        $flow->start($session);

        $this->expectException(AuthenticationException::class);
        $flow->complete($session, ['code' => 'authorization-code', 'state' => 'attacker-state']);
    }

    /** @throws \Exception */
    public function testRejectsAnExpiredAuthorizationRequest(): void
    {
        $clock = new MockClock(new \DateTimeImmutable('2026-12-31T12:00:00+00:00'));
        $flow = $this->createFlow($clock);
        $session = new Session(new MockArraySessionStorage());
        $flow->start($session);
        $clock->sleep(360);

        $this->expectException(AuthenticationException::class);
        $flow->complete($session, [
            'code' => 'authorization-code',
            'state' => $this->authorizationParameters['state'],
        ]);
    }

    public function testRejectsAnIdTokenWithoutProviderSessionId(): void
    {
        $clock = new MockClock(new \DateTimeImmutable('2026-12-31T12:00:00+00:00'));
        $flow = $this->createFlow($clock);
        $session = new Session(new MockArraySessionStorage());
        $flow->start($session);
        unset($this->claims['sid']);

        try {
            $flow->complete($session, [
                'code' => 'authorization-code',
                'state' => $this->authorizationParameters['state'],
            ]);
            self::fail('An ID token without a provider session ID must not create an app session.');
        } catch (AuthenticationException) {
            self::assertNull($session->get('oidc.authorization_request'));
        }
    }

    public function testRejectsAnIdTokenWithoutMfa(): void
    {
        $flow = $this->createFlow(new MockClock(new \DateTimeImmutable('2026-12-31T12:00:00+00:00')));
        $session = new Session(new MockArraySessionStorage());
        $flow->start($session);
        $this->claims['amr'] = ['pwd'];

        $this->expectException(AuthenticationException::class);
        $flow->complete($session, [
            'code' => 'authorization-code',
            'state' => $this->authorizationParameters['state'],
        ]);
    }

    public function createAuthorizationUri(array $parameters): string
    {
        $this->authorizationParameters = $parameters;

        return 'https://idp.example/authorize';
    }

    public function exchangeAuthorizationCode(array $parameters, array $authSession): array
    {
        ++$this->callbackCalls;
        $this->callbackParameters = $parameters;
        $this->authSession = $authSession;
        $this->claims['nonce'] = $authSession['nonce'];

        return $this->claims;
    }

    public function createLogoutUri(?string $logoutHint = null): ?string
    {
        return null;
    }

    public function verifyBackchannelLogoutToken(string $logoutToken): array
    {
        return [];
    }

    private function createFlow(MockClock $clock): OidcAuthorizationFlow
    {
        $configuration = new OidcConfiguration(
            true,
            self::ISSUER,
            self::CLIENT_ID,
            'synthetic-secret',
            'https://clubman.example/login/oidc/callback',
            'https://clubman.example/login',
            'client_secret_basic',
        );
        $claimsPolicy = new OidcClaimsPolicy(self::ISSUER, self::CLIENT_ID, $clock);
        $this->claims = [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => self::SUBJECT,
            'sid' => 'synthetic-provider-session',
            'iat' => $clock->now()->getTimestamp(),
            'exp' => $clock->now()->getTimestamp() + 3600,
            'nonce' => '',
            'amr' => ['pwd', 'mfa'],
        ];
        $this->callbackCalls = 0;

        return new OidcAuthorizationFlow($configuration, $this, $claimsPolicy, $clock);
    }
}
