<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Infrastructure\Security\FacileOidcProviderClient;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use Facile\JoseVerifier\Exception\InvalidTokenExceptionInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FacileOidcProviderClientTest extends TestCase
{
    private const string ISSUER = 'https://clubman.example.auth0.com/';
    private const string CLIENT_ID = 'clubman-client';

    public function testLogoutTokenSignatureIsVerifiedAgainstDiscoveredJwks(): void
    {
        [$privateKey, $jwks] = $this->createKeyPair();
        $claims = $this->validClaims();
        $client = $this->createProviderClient($jwks);

        $verifiedClaims = $client->verifyBackchannelLogoutToken($this->sign($claims, $privateKey));

        self::assertSame($claims['iss'], $verifiedClaims['iss']);
        self::assertSame($claims['aud'], $verifiedClaims['aud']);
        self::assertSame($claims['sub'], $verifiedClaims['sub']);
        self::assertSame($claims['jti'], $verifiedClaims['jti']);
        self::assertSame([], $verifiedClaims['events']['http://schemas.openid.net/event/backchannel-logout']);
    }

    public function testLogoutTokenWithAnInvalidSignatureIsRejected(): void
    {
        [$privateKey, $jwks] = $this->createKeyPair();
        $claims = $this->validClaims();
        $jwt = $this->sign($claims, $privateKey);
        $parts = explode('.', $jwt);
        $parts[2] = self::base64UrlEncode(random_bytes(256));
        $client = $this->createProviderClient($jwks);

        $this->expectException(InvalidTokenExceptionInterface::class);
        $client->verifyBackchannelLogoutToken(implode('.', $parts));
    }

    public function testLogoutUriCarriesTheCurrentProviderSessionHint(): void
    {
        [, $jwks] = $this->createKeyPair();
        $client = $this->createProviderClient($jwks);
        $logoutUri = $client->createLogoutUri('synthetic-provider-session');

        self::assertIsString($logoutUri);
        parse_str((string) parse_url($logoutUri, PHP_URL_QUERY), $query);
        self::assertSame('synthetic-provider-session', $query['logout_hint']);
        self::assertSame('https://clubman.example/login', $query['post_logout_redirect_uri']);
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

    private function createProviderClient(string $jwks): FacileOidcProviderClient
    {
        $discovery = json_encode([
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER . 'authorize',
            'token_endpoint' => self::ISSUER . 'oauth/token',
            'jwks_uri' => self::ISSUER . '.well-known/jwks.json',
            'end_session_endpoint' => self::ISSUER . 'oidc/logout',
            'response_types_supported' => ['code'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic'],
            'backchannel_logout_supported' => true,
            'backchannel_logout_session_supported' => true,
        ], JSON_THROW_ON_ERROR);
        $httpClient = new MockHttpClient([
            new MockResponse($discovery, ['http_code' => 200]),
            new MockResponse($jwks, ['http_code' => 200]),
        ]);

        return new FacileOidcProviderClient(
            new OidcConfiguration(
                true,
                self::ISSUER,
                self::CLIENT_ID,
                'synthetic-client-secret',
                'https://clubman.example/login/oidc/callback',
                'https://clubman.example/login',
                'client_secret_basic',
            ),
            $httpClient,
            new ArrayAdapter(),
        );
    }

    /** @param array<string, mixed> $claims */
    private function sign(array $claims, \OpenSSLAsymmetricKey $privateKey): string
    {
        $header = self::base64UrlEncode(json_encode(['alg' => 'RS256', 'kid' => 'synthetic-key'], JSON_THROW_ON_ERROR));
        $payload = self::base64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR));
        $signingInput = $header . '.' . $payload;
        if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            self::fail('Unable to sign the synthetic OIDC logout token.');
        }

        return $signingInput . '.' . self::base64UrlEncode($signature);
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
            'iat' => time(),
            'exp' => time() + 300,
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => (object) []],
        ];
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}