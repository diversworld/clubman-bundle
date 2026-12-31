<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use Facile\JoseVerifier\Builder\IdTokenVerifierBuilder;
use Facile\JoseVerifier\JWK\JwksProviderBuilder;
use Facile\OpenIDClient\Client\ClientBuilder;
use Facile\OpenIDClient\Client\Metadata\ClientMetadata;
use Facile\OpenIDClient\Issuer\IssuerBuilder;
use Facile\OpenIDClient\Service\AuthorizationService;
use Facile\OpenIDClient\Service\Builder\AuthorizationServiceBuilder;
use Facile\OpenIDClient\Session\AuthSession;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use stdClass;

final readonly class FacileOidcProviderClient implements OidcProviderClient
{
    public function __construct(
        private OidcConfiguration $configuration,
        private HttpClientInterface $httpClient,
        private CacheItemPoolInterface $cachePool,
    ) {
    }

    public function createAuthorizationUri(array $parameters): string
    {
        [$client, $authorizationService] = $this->buildClient();

        return $authorizationService->getAuthorizationUri($client, $parameters);
    }

    public function exchangeAuthorizationCode(array $parameters, array $authSession): array
    {
        [$client, $authorizationService] = $this->buildClient();
        $tokenSet = $authorizationService->callback(
            $client,
            $parameters,
            $this->configuration->getRedirectUri(),
            AuthSession::fromArray($authSession),
        );

        if ($tokenSet->getIdToken() === null) {
            throw new LogicException('The OIDC provider did not return an ID token.');
        }

        return $tokenSet->claims();
    }

    public function createLogoutUri(?string $logoutHint = null): ?string
    {
        [$client] = $this->buildClient();
        $endpoint = $client->getIssuer()->getMetadata()->get('end_session_endpoint');

        if (!is_string($endpoint) || $endpoint === '') {
            return null;
        }

        self::assertHttpsEndpoint($endpoint);
        $query = http_build_query([
            'client_id' => $this->configuration->getClientId(),
            'logout_hint' => $logoutHint,
            'post_logout_redirect_uri' => $this->configuration->getPostLogoutRedirectUri(),
        ], '', '&', PHP_QUERY_RFC3986);

        if ($logoutHint === null) {
            $query = http_build_query([
                'client_id' => $this->configuration->getClientId(),
                'post_logout_redirect_uri' => $this->configuration->getPostLogoutRedirectUri(),
            ], '', '&', PHP_QUERY_RFC3986);
        }

        return $endpoint . (str_contains($endpoint, '?') ? '&' : '?') . $query;
    }

    public function verifyBackchannelLogoutToken(string $logoutToken): array
    {
        [$client] = $this->buildClient();
        $issuer = $client->getIssuer();
        $metadata = $issuer->getMetadata();

        if (
            $metadata->get('backchannel_logout_supported') !== true
            || $metadata->get('backchannel_logout_session_supported') !== true
        ) {
            throw new LogicException('The configured OIDC provider does not advertise Back-Channel Logout support.');
        }

        $claims = IdTokenVerifierBuilder::create($metadata->toArray(), $client->getMetadata()->toArray())
            ->withJwksProvider($issuer->getJwksProvider())
            ->build()
            ->verify($logoutToken);

        $segments = explode('.', $logoutToken);
        $payloadSegment = $segments[1] ?? null;
        $decodedPayload = is_string($payloadSegment)
            ? base64_decode(strtr($payloadSegment, '-_', '+/'), true)
            : false;
        if (!is_string($decodedPayload)) {
            throw new CustomUserMessageAuthenticationException('Der OIDC-Abmeldeaufruf konnte nicht sicher bestätigt werden.');
        }

        try {
            $payload = json_decode($decodedPayload, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new CustomUserMessageAuthenticationException('Der OIDC-Abmeldeaufruf konnte nicht sicher bestätigt werden.');
        }

        $events = $payload instanceof stdClass ? ($payload->events ?? null) : null;
        $logoutEvent = $events instanceof stdClass
            ? (get_object_vars($events)['http://schemas.openid.net/event/backchannel-logout'] ?? null)
            : null;
        if (!$logoutEvent instanceof stdClass || get_object_vars($logoutEvent) !== []) {
            throw new CustomUserMessageAuthenticationException('Der OIDC-Abmeldeaufruf konnte nicht sicher bestätigt werden.');
        }

        return $claims;
    }

    /** @return array{\Facile\OpenIDClient\Client\ClientInterface, AuthorizationService} */
    private function buildClient(): array
    {
        $this->configuration->assertUsable();

        $httpClient = new Psr18Client($this->httpClient);
        $psr17Factory = new Psr17Factory();
        $cache = new Psr16Cache($this->cachePool);

        $metadataProviderBuilder = (new \Facile\OpenIDClient\Issuer\Metadata\Provider\MetadataProviderBuilder())
            ->setHttpClient($httpClient)
            ->setRequestFactory($psr17Factory)
            ->setUriFactory($psr17Factory)
            ->setCache($cache)
            ->setCacheTtl(300);
        $jwksProviderBuilder = (new JwksProviderBuilder())
            ->withHttpClient($httpClient)
            ->withRequestFactory($psr17Factory)
            ->withCache($cache)
            ->withCacheTtl(300);
        $issuer = (new IssuerBuilder())
            ->setMetadataProviderBuilder($metadataProviderBuilder)
            ->setJwksProviderBuilder($jwksProviderBuilder)
            ->build(rtrim($this->configuration->getIssuer(), '/') . '/.well-known/openid-configuration');
        $issuerMetadata = $issuer->getMetadata();

        if (!hash_equals($this->configuration->getIssuer(), $issuerMetadata->getIssuer())) {
            throw new LogicException('The OIDC discovery issuer does not match the configured issuer exactly.');
        }

        self::assertHttpsEndpoint($issuerMetadata->getAuthorizationEndpoint());
        self::assertHttpsEndpoint($issuerMetadata->getJwksUri());
        $tokenEndpoint = $issuerMetadata->getTokenEndpoint();
        if ($tokenEndpoint === null) {
            throw new LogicException('The OIDC provider has no token endpoint.');
        }
        self::assertHttpsEndpoint($tokenEndpoint);

        $supportedAuthMethods = $issuerMetadata->get('token_endpoint_auth_methods_supported');
        if (
            is_array($supportedAuthMethods)
            && !in_array($this->configuration->getTokenEndpointAuthMethod(), $supportedAuthMethods, true)
        ) {
            throw new LogicException('The configured OIDC token endpoint authentication method is unsupported.');
        }

        $clientMetadata = ClientMetadata::fromArray([
            'client_id' => $this->configuration->getClientId(),
            'client_secret' => $this->configuration->getClientSecret(),
            'token_endpoint_auth_method' => $this->configuration->getTokenEndpointAuthMethod(),
            'redirect_uris' => [$this->configuration->getRedirectUri()],
            'post_logout_redirect_uris' => [$this->configuration->getPostLogoutRedirectUri()],
        ]);
        $client = (new ClientBuilder())
            ->setIssuer($issuer)
            ->setClientMetadata($clientMetadata)
            ->setJwksProvider($issuer->getJwksProvider())
            ->setHttpClient($httpClient)
            ->build();
        $authorizationService = (new AuthorizationServiceBuilder())
            ->setHttpClient($httpClient)
            ->setRequestFactory($psr17Factory)
            ->build();

        return [$client, $authorizationService];
    }

    private static function assertHttpsEndpoint(string $endpoint): void
    {
        $parts = parse_url($endpoint);
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || !isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
        ) {
            throw new LogicException('OIDC discovery returned a non-HTTPS endpoint.');
        }
    }
}
