<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Infrastructure\Security\OidcLogoutTokenPolicy;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class OidcLogoutTokenPolicyTest extends TestCase
{
    private const string ISSUER = 'https://clubman.example.auth0.com/';
    private const string CLIENT_ID = 'clubman-client';

    public function testAcceptsARecentSignedLogoutTokenShape(): void
    {
        $claims = $this->validClaims();

        self::assertSame([
            'issuer' => self::ISSUER,
            'subject' => 'auth0|synthetic-subject',
            'sid' => 'synthetic-provider-session',
            'jti' => 'synthetic-logout-jti',
            'issued_at' => 1798747200,
            'expires_at' => 1798747500,
        ], $this->policy()->assertAcceptable($claims));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidClaims(): iterable
    {
        yield 'different issuer' => [['iss' => 'https://attacker.example/']];
        yield 'different audience' => [['aud' => 'another-client']];
        yield 'wrong authorized party' => [['aud' => [self::CLIENT_ID, 'another-client'], 'azp' => 'another-client']];
        yield 'expired token' => [['exp' => 1798747199]];
        yield 'old token' => [['iat' => 1798746899]];
        yield 'future token' => [['iat' => 1798747231]];
        yield 'missing subject' => [['sub' => null]];
        yield 'missing session id' => [['sid' => null]];
        yield 'missing jti' => [['jti' => null]];
        yield 'wrong event' => [['events' => ['https://attacker.example/event' => []]]];
        yield 'event has values' => [['events' => ['http://schemas.openid.net/event/backchannel-logout' => ['logout' => true]]]];
        yield 'nonce is prohibited' => [['nonce' => 'unexpected']];
    }

    #[DataProvider('invalidClaims')]
    public function testRejectsInvalidLogoutTokenClaims(array $overrides): void
    {
        $this->expectException(AuthenticationException::class);
        $this->policy()->assertAcceptable(array_replace($this->validClaims(), $overrides));
    }

    /** @return array<string, mixed> */
    private function validClaims(): array
    {
        return [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => 'auth0|synthetic-subject',
            'sid' => 'synthetic-provider-session',
            'jti' => 'synthetic-logout-jti',
            'iat' => 1798747200,
            'exp' => 1798747500,
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => []],
        ];
    }

    private function policy(): OidcLogoutTokenPolicy
    {
        return new OidcLogoutTokenPolicy(
            self::ISSUER,
            self::CLIENT_ID,
            new MockClock(new DateTimeImmutable('@1798747200')),
        );
    }
}