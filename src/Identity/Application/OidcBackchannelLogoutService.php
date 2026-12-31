<?php

declare(strict_types=1);

namespace App\Identity\Application;

use App\Identity\Infrastructure\Security\OidcConfiguration;
use App\Identity\Infrastructure\Security\OidcLogoutTokenPolicy;
use App\Identity\Infrastructure\Security\OidcProviderClient;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

final readonly class OidcBackchannelLogoutService
{
    public function __construct(
        private Connection $connection,
        private OidcConfiguration $configuration,
        private OidcProviderClient $provider,
        private OidcLogoutTokenPolicy $policy,
        private ClockInterface $clock,
    ) {
    }

    public function process(string $logoutToken): bool
    {
        $this->configuration->assertUsable();
        $logout = $this->policy->assertAcceptable($this->provider->verifyBackchannelLogoutToken($logoutToken));
        $this->connection->beginTransaction();

        try {
            $this->connection->fetchAssociative(<<<'SQL'
                SELECT id
                FROM identity_account
                WHERE issuer = :issuer
                  AND subject = :subject
                  AND BINARY issuer = BINARY :issuer
                  AND BINARY subject = BINARY :subject
                LIMIT 1
                FOR UPDATE
                SQL, [
                    'issuer' => $logout['issuer'],
                    'subject' => $logout['subject'],
                ]);

            $this->connection->insert('oidc_logout_token_jti', [
                'id' => Uuid::v7()->toBinary(),
                'issuer' => $logout['issuer'],
                'provider_sid' => $logout['sid'],
                'jti' => $logout['jti'],
                'issued_at' => (new DateTimeImmutable('@' . $logout['issued_at']))
                    ->setTimezone(new DateTimeZone('UTC'))
                    ->format('Y-m-d H:i:s.u'),
                'expires_at' => (new DateTimeImmutable('@' . $logout['expires_at']))
                    ->setTimezone(new DateTimeZone('UTC'))
                    ->format('Y-m-d H:i:s.u'),
            ]);

            $revokedSessions = $this->connection->executeStatement(<<<'SQL'
                UPDATE identity_account_oidc_session app_session
                INNER JOIN identity_account account ON account.id = app_session.account_id
                SET app_session.revoked_at = :revoked_at
                WHERE BINARY app_session.issuer = BINARY :issuer
                  AND BINARY app_session.provider_sid = BINARY :provider_sid
                  AND BINARY account.subject = BINARY :subject
                  AND app_session.revoked_at IS NULL
                SQL, [
                    'revoked_at' => $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
                    'issuer' => $logout['issuer'],
                    'provider_sid' => $logout['sid'],
                    'subject' => $logout['subject'],
                ]);

            $this->connection->commit();

            return $revokedSessions > 0;
        } catch (UniqueConstraintViolationException) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            return false;
        } catch (Throwable $exception) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }
}
