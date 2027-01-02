<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Console\CreateAdminUserCommand;
use App\Tests\Support\TenantTestData;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use UnexpectedValueException;

final class CreateAdminUserCommandTest extends KernelTestCase
{
    public function testReusesOnlyTheByteExactExistingIdentity(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $existingUser = TenantTestData::createIdentity($connection);
            $slug = 'synthetic-' . bin2hex(random_bytes(5));
            $command = self::getContainer()->get(CreateAdminUserCommand::class);
            if (!$command instanceof CreateAdminUserCommand) {
                throw new UnexpectedValueException('The admin bootstrap command service has an unexpected type.');
            }

            $tester = new CommandTester($command);
            $exitCode = $tester->execute([
                '--tenant-name' => 'Exaktes Identitätskonto',
                '--tenant-slug' => $slug,
                '--issuer' => $existingUser->getIssuer(),
                '--subject' => $existingUser->getSubject(),
            ]);

            self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
            $grant = $connection->fetchAssociative(<<<'SQL'
                SELECT membership.tenant_id, membership.account_id, role.role_code
                FROM tenant_account_role role
                INNER JOIN tenant_account membership
                    ON membership.tenant_id = role.tenant_id AND membership.account_id = role.account_id
                INNER JOIN tenant ON tenant.id = membership.tenant_id
                WHERE tenant.slug = ?
                SQL, [$slug]);

            self::assertIsArray($grant);
            self::assertSame($existingUser->getId()->toBinary(), $grant['account_id']);
            self::assertSame('club_admin', $grant['role_code']);
            $audit = $connection->fetchAssociative(
                'SELECT tenant_id, actor_kind, subject_account_id, action_code, role_code FROM audit_event WHERE tenant_id = ?',
                [$grant['tenant_id']],
            );
            self::assertIsArray($audit);
            self::assertSame('provisioning', $audit['actor_kind']);
            self::assertSame($existingUser->getId()->toBinary(), $audit['subject_account_id']);
            self::assertSame('role.granted', $audit['action_code']);
            self::assertSame('club_admin', $audit['role_code']);
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }
    }

    public function testCreatesOidcAccountAndTenantScopedAdminGrant(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $command = self::getContainer()->get(CreateAdminUserCommand::class);
            if (!$command instanceof CreateAdminUserCommand) {
                throw new UnexpectedValueException('The admin bootstrap command service has an unexpected type.');
            }

            $issuer = 'https://identity.example.test';
            $subject = 'synthetic-' . bin2hex(random_bytes(8));
            $slug = 'synthetic-' . bin2hex(random_bytes(5));
            $tester = new CommandTester($command);
            $exitCode = $tester->execute([
                '--tenant-name' => 'Synthetischer Verein',
                '--tenant-slug' => $slug,
                '--issuer' => $issuer,
                '--subject' => $subject,
            ]);

            self::assertSame(Command::SUCCESS, $exitCode, $tester->getDisplay());
            self::assertStringContainsString('Tenant ID:', $tester->getDisplay());
            self::assertStringContainsString('No password was created', $tester->getDisplay());

            $grant = $connection->fetchAssociative(<<<'SQL'
                SELECT tenant.id AS tenant_id, tenant.name AS tenant_name, tenant.slug,
                    membership.account_id AS account_id, role.role_code,
                    account.issuer, account.subject, settings.id AS settings_id
                FROM tenant_account_role role
                INNER JOIN tenant_account membership
                    ON membership.tenant_id = role.tenant_id AND membership.account_id = role.account_id
                INNER JOIN tenant ON tenant.id = membership.tenant_id
                INNER JOIN identity_account account ON account.id = membership.account_id
                INNER JOIN tenant_settings settings ON settings.tenant_id = tenant.id
                WHERE account.issuer = ? AND account.subject = ?
                SQL, [$issuer, $subject]);

            self::assertIsArray($grant);
            self::assertSame('Synthetischer Verein', $grant['tenant_name']);
            self::assertSame($slug, $grant['slug']);
            self::assertSame('club_admin', $grant['role_code']);
            self::assertSame($issuer, $grant['issuer']);
            self::assertSame($subject, $grant['subject']);
            self::assertIsString($grant['settings_id']);

            $audit = $connection->fetchAssociative(
                'SELECT tenant_id, actor_kind, subject_account_id, action_code, role_code FROM audit_event WHERE tenant_id = ?',
                [$grant['tenant_id']],
            );
            self::assertIsArray($audit);
            self::assertSame('provisioning', $audit['actor_kind']);
            self::assertSame($grant['tenant_id'], $audit['tenant_id']);
            self::assertSame($grant['account_id'], $audit['subject_account_id']);
            self::assertSame('role.granted', $audit['action_code']);
            self::assertSame('club_admin', $audit['role_code']);

            $entityManager = self::getContainer()->get(EntityManagerInterface::class);
            if (!$entityManager instanceof EntityManagerInterface) {
                throw new UnexpectedValueException('The Doctrine entity manager service has an unexpected type.');
            }

            $entityManager->clear();
            $user = $entityManager->getRepository(User::class)->findOneBy(['issuer' => $issuer, 'subject' => $subject]);
            self::assertInstanceOf(User::class, $user);
            self::assertSame(['ROLE_USER'], $user->getRoles());
        } finally {
            $connection->rollBack();
        }
    }

    public function testRejectsCollationEquivalentSubjectAndRollsBackTenantCreation(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        if (!$connection instanceof Connection) {
            throw new UnexpectedValueException('The Doctrine connection service has an unexpected type.');
        }

        $connection->beginTransaction();

        try {
            $existingUser = TenantTestData::createIdentity($connection);
            $slug = 'synthetic-' . bin2hex(random_bytes(5));
            $command = self::getContainer()->get(CreateAdminUserCommand::class);
            if (!$command instanceof CreateAdminUserCommand) {
                throw new UnexpectedValueException('The admin bootstrap command service has an unexpected type.');
            }

            $tester = new CommandTester($command);
            $exitCode = $tester->execute([
                '--tenant-name' => 'Falscher Subject-Test',
                '--tenant-slug' => $slug,
                '--issuer' => $existingUser->getIssuer(),
                '--subject' => $existingUser->getSubject() . ' ',
            ]);

            self::assertSame(Command::FAILURE, $exitCode, $tester->getDisplay());
            self::assertMatchesRegularExpression('/matches only because of the database\s+collation/', $tester->getDisplay());
            self::assertFalse($connection->fetchOne('SELECT 1 FROM tenant WHERE slug = ?', [$slug]));
        } finally {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }
    }
}
