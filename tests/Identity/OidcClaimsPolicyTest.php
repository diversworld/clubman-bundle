<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Infrastructure\Security\OidcClaimsPolicy;
use App\Identity\Domain\OidcIdentity;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class OidcClaimsPolicyTest extends TestCase
{
    private const string ISSUER = 'https://clubman.example.auth0.com/';
    private const string CLIENT_ID = 'clubman-client';
    private const string SUBJECT = 'auth0|synthetic-user';
    private const string NONCE = 'nonce-value';

    /** @throws \Exception */
    public function testAcceptsOnlyAnMfaAuthenticatedIdentityForTheConfiguredClient(): void
    {
        $identity = $this->policy()->assertAcceptable($this->validClaims(), self::NONCE);

        self::assertInstanceOf(OidcIdentity::class, $identity);
        self::assertSame(self::SUBJECT, $identity->subject);
        self::assertSame('provider-session', $identity->sessionId);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidClaims(): iterable
    {
        yield 'different issuer' => [['iss' => 'https://attacker.example/']];
        yield 'different audience' => [['aud' => 'another-client']];
        yield 'wrong authorized party' => [['aud' => [self::CLIENT_ID, 'another-client'], 'azp' => 'another-client']];
        yield 'expired token' => [['exp' => 1767225600]];
        yield 'future issued-at' => [['iat' => 1893456000]];
        yield 'null nonce' => [['nonce' => null]];
        yield 'wrong subject type' => [['sub' => ['not-a-subject']]];
        yield 'missing provider session' => [['sid' => null]];
        yield 'MFA not performed' => [['amr' => ['pwd']]];
        yield 'malformed MFA methods' => [['amr' => 'mfa']];
    }

    #[DataProvider('invalidClaims')]
    /** @throws \Exception */
    public function testRejectsClaimsThatDoNotProveTheRequiredAuthentication(array $overrides): void
    {
        $claims = array_replace($this->validClaims(), $overrides);

        $this->expectException(AuthenticationException::class);
        $this->policy()->assertAcceptable($claims, self::NONCE);
    }

    /** @throws \Exception */
    public function testRejectsAResponseBoundToAnotherBrowserNonce(): void
    {
        $this->expectException(AuthenticationException::class);
        $this->policy()->assertAcceptable($this->validClaims(), 'different-browser-nonce');
    }

    /** @return array<string, mixed> */
    /** @throws \Exception */
    private function validClaims(): array
    {
        $now = new DateTimeImmutable('2026-12-31T12:00:00+00:00');

        return [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => self::SUBJECT,
            'sid' => 'provider-session',
            'iat' => $now->getTimestamp(),
            'exp' => $now->getTimestamp() + 300,
            'nonce' => self::NONCE,
            'amr' => ['pwd', 'mfa'],
        ];
    }

    /** @throws \Exception */
    private function policy(): OidcClaimsPolicy
    {
        return new OidcClaimsPolicy(
            self::ISSUER,
            self::CLIENT_ID,
            new MockClock(new DateTimeImmutable('2026-12-31T12:00:00+00:00')),
        );
    }
}
