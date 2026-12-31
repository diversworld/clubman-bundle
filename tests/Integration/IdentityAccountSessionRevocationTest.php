<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Identity\Application\IdentityAccountStatusService;
use App\Identity\Domain\User;
use App\Identity\Infrastructure\Security\IdentityAccountUserProvider;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use UnexpectedValueException;

final class IdentityAccountSessionRevocationTest extends KernelTestCase
{
    public function testOidcLookupRequiresTheExactActiveIssuerAndSubjectPair(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        $provider = self::getContainer()->get(IdentityAccountUserProvider::class);
        if (!$connection instanceof Connection || !$provider instanceof IdentityAccountUserProvider) {
            throw new UnexpectedValueException('An identity session service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $discoveryIssuer = 'https://tenant.example.auth0.com/';
            $subject = 'auth0|Synthetic-Subject';
            $connection->executeStatement(
                'UPDATE identity_account SET issuer = ?, subject = ? WHERE id = ?',
                [$discoveryIssuer, $subject, $user->getId()->toBinary()],
            );

            $resolvedUser = $provider->loadUserByIssuerAndSubject($discoveryIssuer, $subject);
            self::assertInstanceOf(User::class, $resolvedUser);
            self::assertSame($user->getId()->toRfc4122(), $resolvedUser->getId()->toRfc4122());

            foreach ([
                ['https://tenant.example.auth0.com', $subject],
                ['https://TENANT.example.auth0.com/', $subject],
                [$discoveryIssuer, strtolower($subject)],
                [$discoveryIssuer, 'different-subject'],
            ] as [$issuer, $candidateSubject]) {
                try {
                    $provider->loadUserByIssuerAndSubject($issuer, $candidateSubject);
                    self::fail('An OIDC identity with a non-exact issuer or subject must not resolve.');
                } catch (UserNotFoundException) {
                    self::assertTrue(true);
                }
            }

            $connection->executeStatement(
                'UPDATE identity_account SET status = ? WHERE id = ?',
                [User::STATUS_SUSPENDED, $user->getId()->toBinary()],
            );
            try {
                $provider->loadUserByIssuerAndSubject($discoveryIssuer, $subject);
                self::fail('A suspended OIDC identity must not resolve.');
            } catch (UserNotFoundException) {
                self::assertSame(User::STATUS_SUSPENDED, $connection->fetchOne(
                    'SELECT status FROM identity_account WHERE id = ?',
                    [$user->getId()->toBinary()],
                ));
            }
        } finally {
            $connection->rollBack();
        }
    }

    public function testSuspensionAndReactivationNeverRestoreAnOldSession(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        $provider = self::getContainer()->get(IdentityAccountUserProvider::class);
        if (!$connection instanceof Connection || !$provider instanceof IdentityAccountUserProvider) {
            throw new UnexpectedValueException('An identity session service has an unexpected type.');
        }
        $statusService = new IdentityAccountStatusService($connection);

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $otherUser = TenantTestData::createIdentity($connection);
            $session = $provider->loadUserByIdentifier($user->getUserIdentifier());
            $otherSession = $provider->loadUserByIdentifier($otherUser->getUserIdentifier());
            self::assertInstanceOf(User::class, $session);
            self::assertInstanceOf(User::class, $otherSession);
            self::assertSame(1, $session->getSessionVersion());

            $statusService->suspend($user->getId());
            try {
                $provider->refreshUser($session);
                self::fail('A suspended account must invalidate its existing session.');
            } catch (UserNotFoundException) {
                self::assertSame(User::STATUS_SUSPENDED, $connection->fetchOne(
                    'SELECT status FROM identity_account WHERE id = ?',
                    [$user->getId()->toBinary()],
                ));
            }
            self::assertInstanceOf(User::class, $provider->refreshUser($otherSession));

            $statusService->reactivate($user->getId());
            self::assertSame(3, (int) $connection->fetchOne(
                'SELECT session_version FROM identity_account WHERE id = ?',
                [$user->getId()->toBinary()],
            ));
            try {
                $provider->refreshUser($session);
                self::fail('Reactivation must not restore a session issued before suspension.');
            } catch (UserNotFoundException) {
                self::assertSame(3, $provider->loadUserByIdentifier($user->getUserIdentifier())->getSessionVersion());
            }

            $statusService->revoke($user->getId());
            try {
                $provider->loadUserByIdentifier($user->getUserIdentifier());
                self::fail('A revoked account must not be loaded for authentication.');
            } catch (UserNotFoundException) {
                self::assertSame(User::STATUS_REVOKED, $connection->fetchOne(
                    'SELECT status FROM identity_account WHERE id = ?',
                    [$user->getId()->toBinary()],
                ));
            }
        } finally {
            $connection->rollBack();
        }
    }

    public function testSessionRevocationLeavesTheAccountActiveButInvalidatesOnlyItsOldSession(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        $provider = self::getContainer()->get(IdentityAccountUserProvider::class);
        if (!$connection instanceof Connection || !$provider instanceof IdentityAccountUserProvider) {
            throw new UnexpectedValueException('An identity session service has an unexpected type.');
        }
        $statusService = new IdentityAccountStatusService($connection);

        $connection->beginTransaction();

        try {
            $user = TenantTestData::createIdentity($connection);
            $oldSession = $provider->loadUserByIdentifier($user->getUserIdentifier());
            $statusService->revokeSessions($user->getId());

            self::assertSame(User::STATUS_ACTIVE, $connection->fetchOne(
                'SELECT status FROM identity_account WHERE id = ?',
                [$user->getId()->toBinary()],
            ));
            try {
                $provider->refreshUser($oldSession);
                self::fail('A revoked session must not refresh.');
            } catch (UserNotFoundException) {
                $freshSession = $provider->loadUserByIdentifier($user->getUserIdentifier());
                self::assertSame(2, $freshSession->getSessionVersion());
            }
        } finally {
            $connection->rollBack();
        }
    }
}
