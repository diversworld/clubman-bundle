<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Uid\Uuid;

final readonly class IdentityAccountUserProvider implements UserProviderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        try {
            $id = Uuid::fromString($identifier)->toBinary();
        } catch (\InvalidArgumentException $exception) {
            throw new UserNotFoundException('The identity account could not be found.', previous: $exception);
        }

        return $this->loadActiveAccount($this->connection->fetchAssociative(<<<'SQL'
            SELECT id, issuer, subject, status, session_version
            FROM identity_account
            WHERE id = :id
            SQL, ['id' => $id]));
    }

    public function loadUserByIssuerAndSubject(string $issuer, string $subject): UserInterface
    {
        return $this->loadActiveAccount($this->connection->fetchAssociative(<<<'SQL'
            SELECT id, issuer, subject, status, session_version
            FROM identity_account
            WHERE BINARY issuer = BINARY :issuer
              AND BINARY subject = BINARY :subject
            SQL, ['issuer' => $issuer, 'subject' => $subject]));
    }

    /** @param array<string, mixed>|false $record */
    private function loadActiveAccount(array|false $record): User
    {
        if ($record === false || $record['status'] !== User::STATUS_ACTIVE) {
            throw new UserNotFoundException('The identity account could not be found.');
        }

        return User::fromIdentityAccount(
            Uuid::fromBinary((string) $record['id']),
            (string) $record['issuer'],
            (string) $record['subject'],
            (string) $record['status'],
            (int) $record['session_version'],
        );
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $refreshedUser = $this->loadUserByIdentifier($user->getUserIdentifier());
        if (!$refreshedUser instanceof User || $refreshedUser->getSessionVersion() !== $user->getSessionVersion()) {
            throw new UserNotFoundException('The identity account session is no longer valid.');
        }

        $sessionBinding = $user->getSessionBinding();
        $providerSessionId = $user->getProviderSessionId();
        if ($providerSessionId !== null && $sessionBinding === null) {
            throw new UserNotFoundException('The identity account session is no longer valid.');
        }
        if ($sessionBinding !== null) {
            if ($providerSessionId === null || $this->connection->fetchOne(<<<'SQL'
                SELECT 1
                FROM identity_account_oidc_session
                WHERE account_id = :account_id
                  AND provider_sid = :provider_sid
                  AND session_binding = :session_binding
                  AND revoked_at IS NULL
                SQL, [
                    'account_id' => $user->getId()->toBinary(),
                    'provider_sid' => $providerSessionId,
                    'session_binding' => $sessionBinding,
                ]) === false) {
                throw new UserNotFoundException('The identity account session is no longer valid.');
            }

            $refreshedUser = $refreshedUser
                ->withProviderSessionId($providerSessionId)
                ->withSessionBinding($sessionBinding);
        }

        return $refreshedUser;
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, User::class, true);
    }
}
