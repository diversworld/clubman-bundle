<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\OidcIdentity;
use App\Identity\Infrastructure\Security\FacileOidcProviderClient;
use App\Identity\Infrastructure\Security\OidcAuthorizationFlow;
use App\Identity\Infrastructure\Security\OidcClaimsPolicy;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use DateTimeImmutable;
use Facile\JoseVerifier\Exception\InvalidTokenExceptionInterface;
use LogicException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class OidcAuthorizationClientIntegrationTest extends TestCase
{
    private const string ISSUER = 'https://clubman.example.auth0.com/';
    private const string CLIENT_ID = 'clubman-client';
    private const string REDIRECT_URI = 'https://clubman.example/login/oidc/callback';

    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $httpRequests = [];

    private ?string $expectedNonce = null;

    public function testAuthorizationCodeFlowVerifiesSignedTokenAndSendsPkceVerifier(): void
    {
        [$flow, $session, $authorization] = $this->startFlow();
        $storedRequest = $this->findPendingRequest($session);

        $identity = $flow->complete($session, [
            'code' => 'synthetic-authorization-code',
            'state' => $authorization['state'],
        ]);

        self::assertInstanceOf(OidcIdentity::class, $identity);
        self::assertSame('auth0|synthetic-subject', $identity->subject);
        self::assertSame('synthetic-provider-session', $identity->sessionId);

        $pending = $session->get('oidc.authorization_request');
        self::assertNull($pending);
        $tokenRequest = $this->findRequest(self::ISSUER . 'oauth/token');
        self::assertSame('POST', $tokenRequest['method']);
        self::assertIsString($tokenRequest['options']['body'] ?? null);
        parse_str($tokenRequest['options']['body'], $tokenParameters);
        self::assertSame('authorization_code', $tokenParameters['grant_type'] ?? null);
        self::assertSame('synthetic-authorization-code', $tokenParameters['code'] ?? null);
        self::assertSame(self::REDIRECT_URI, $tokenParameters['redirect_uri'] ?? null);
        self::assertSame($storedRequest['code_verifier'], $tokenParameters['code_verifier'] ?? null);

        self::assertSame('S256', $authorization['code_challenge_method']);
        self::assertSame(
            self::base64UrlEncode(hash('sha256', $storedRequest['code_verifier'], true)),
            $authorization['code_challenge'],
        );
        self::assertSame($authorization['nonce'], $this->expectedNonce);
        self::assertTrue($this->hasRequest(self::ISSUER . '.well-known/jwks.json'));
    }

    public function testRejectsAnIdTokenWithAnInvalidSignature(): void
    {
        [$flow, $session, $authorization] = $this->startFlow([], true, true);

        $this->expectException(InvalidTokenExceptionInterface::class);
        $flow->complete($session, [
            'code' => 'synthetic-authorization-code',
            'state' => $authorization['state'],
        ]);
    }

    public function testRejectsAnIdTokenForAnotherAudience(): void
    {
        [$flow, $session, $authorization] = $this->startFlow(['aud' => 'another-client']);

        $this->expectException(InvalidTokenExceptionInterface::class);
        $flow->complete($session, [
            'code' => 'synthetic-authorization-code',
            'state' => $authorization['state'],
        ]);
    }

    public function testRejectsAnIdTokenWithAnotherNonce(): void
    {
        [$flow, $session, $authorization] = $this->startFlow(['nonce' => 'different-nonce']);

        $this->expectException(InvalidTokenExceptionInterface::class);
        $flow->complete($session, [
            'code' => 'synthetic-authorization-code',
            'state' => $authorization['state'],
        ]);
    }

    public function testRejectsAnIdTokenWithoutMfa(): void
    {
        [$flow, $session, $authorization] = $this->startFlow(['amr' => ['pwd']]);

        $this->expectException(AuthenticationException::class);
        $flow->complete($session, [
            'code' => 'synthetic-authorization-code',
            'state' => $authorization['state'],
        ]);
    }

    public function testRejectsATokenResponseWithoutAnIdToken(): void
    {
        [$flow, $session, $authorization] = $this->startFlow([], false);

        $this->expectException(LogicException::class);
        $flow->complete($session, [
            'code' => 'synthetic-authorization-code',
            'state' => $authorization['state'],
        ]);
    }

    /** @param array<string, mixed> $claimOverrides
     * @return array{OidcAuthorizationFlow, Session, array<string, string>}
     */
    private function startFlow(array $claimOverrides = [], bool $includeIdToken = true, bool $invalidSignature = false): array
    {
        [$privateKey, $jwks] = $this->createKeyPair();
        $signingKey = $invalidSignature ? $this->createKeyPair()[0] : $privateKey;
        $now = new DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $clock = new MockClock($now);
        $this->httpRequests = [];
        $this->expectedNonce = null;

        $httpClient = new MockHttpClient(function (string $method, string $url, array $options) use (
            $claimOverrides,
            $includeIdToken,
            $jwks,
            $now,
            $signingKey,
        ): MockResponse {
            $this->httpRequests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            if ($url === self::ISSUER . '.well-known/openid-configuration') {
                return new MockResponse(json_encode([
                    'issuer' => self::ISSUER,
                    'authorization_endpoint' => self::ISSUER . 'authorize',
                    'token_endpoint' => self::ISSUER . 'oauth/token',
                    'jwks_uri' => self::ISSUER . '.well-known/jwks.json',
                    'response_types_supported' => ['code'],
                    'subject_types_supported' => ['public'],
                    'id_token_signing_alg_values_supported' => ['RS256'],
                    'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
                ], JSON_THROW_ON_ERROR));
            }

            if ($url === self::ISSUER . 'oauth/token') {
                $claims = array_replace([
                    'iss' => self::ISSUER,
                    'sub' => 'auth0|synthetic-subject',
                    'aud' => self::CLIENT_ID,
                    'exp' => $now->getTimestamp() + 300,
                    'iat' => $now->getTimestamp(),
                    'nonce' => $this->expectedNonce,
                    'sid' => 'synthetic-provider-session',
                    'amr' => ['pwd', 'mfa'],
                ], $claimOverrides);
                $response = [
                    'access_token' => 'synthetic-access-token',
                    'token_type' => 'Bearer',
                    'expires_in' => 300,
                ];
                if ($includeIdToken) {
                    $response['id_token'] = $this->sign($claims, $signingKey);
                }

                return new MockResponse(json_encode($response, JSON_THROW_ON_ERROR));
            }

            if ($url === self::ISSUER . '.well-known/jwks.json') {
                return new MockResponse($jwks);
            }

            return new MockResponse('', ['http_code' => 404]);
        });

        $configuration = new OidcConfiguration(
            true,
            self::ISSUER,
            self::CLIENT_ID,
            'synthetic-client-secret',
            self::REDIRECT_URI,
            'https://clubman.example/login',
            'client_secret_basic',
        );
        $flow = new OidcAuthorizationFlow(
            $configuration,
            new FacileOidcProviderClient($configuration, $httpClient, new ArrayAdapter()),
            new OidcClaimsPolicy(self::ISSUER, self::CLIENT_ID, $clock),
            $clock,
        );
        $session = new Session(new MockArraySessionStorage());
        $authorizationUri = $flow->start($session);
        parse_str((string) parse_url($authorizationUri, PHP_URL_QUERY), $authorization);
        self::assertIsString($authorization['nonce'] ?? null);
        $this->expectedNonce = $authorization['nonce'];

        return [$flow, $session, $authorization];
    }

    /** @return array{OpenSSLAsymmetricKey, string} */
    private function createKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        if (!$key instanceof \OpenSSLAsymmetricKey) {
            self::fail('Unable to generate a synthetic OIDC signing key.');
        }
        $details = openssl_pkey_get_details($key);
        if (!is_array($details) || !is_array($details['rsa'] ?? null)) {
            self::fail('Unable to read the synthetic OIDC signing key.');
        }

        return [$key, json_encode([
            'keys' => [[
                'kty' => 'RSA',
                'kid' => 'synthetic-key',
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => self::base64UrlEncode($details['rsa']['n']),
                'e' => self::base64UrlEncode($details['rsa']['e']),
            ]],
        ], JSON_THROW_ON_ERROR)];
    }

    /** @param array<string, mixed> $claims */
    private function sign(array $claims, \OpenSSLAsymmetricKey $privateKey): string
    {
        $header = self::base64UrlEncode(json_encode(['alg' => 'RS256', 'kid' => 'synthetic-key'], JSON_THROW_ON_ERROR));
        $payload = self::base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR));
        $signingInput = $header . '.' . $payload;
        if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            self::fail('Unable to sign the synthetic OIDC ID token.');
        }

        return $signingInput . '.' . self::base64UrlEncode($signature);
    }

    /** @return array{code_verifier: string} */
    private function findPendingRequest(Session $session): array
    {
        $pending = $session->get('oidc.authorization_request');
        self::assertIsArray($pending);
        self::assertIsString($pending['code_verifier'] ?? null);

        return $pending;
    }

    /** @return array{method: string, url: string, options: array<string, mixed>} */
    private function findRequest(string $url): array
    {
        foreach ($this->httpRequests as $request) {
            if ($request['url'] === $url) {
                return $request;
            }
        }

        self::fail('Expected OIDC HTTP request was not sent: ' . $url);
    }

    private function hasRequest(string $url): bool
    {
        foreach ($this->httpRequests as $request) {
            if ($request['url'] === $url) {
                return true;
            }
        }

        return false;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
