<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Console;

use App\Identity\Domain\User;
use App\Shared\Audit\Application\AuditEventRecorder;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand(name: 'app:user:create-admin', description: 'Creates a new club and grants a specified OIDC identity club-admin access.')]
final class CreateAdminUserCommand extends Command
{
    private const ROLE_CODE = 'club_admin';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditEventRecorder $auditEventRecorder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('tenant-name', null, InputOption::VALUE_REQUIRED, 'Name of the new club')
            ->addOption('tenant-slug', null, InputOption::VALUE_REQUIRED, 'Unique URL-safe slug for the new club')
            ->addOption('issuer', null, InputOption::VALUE_REQUIRED, 'Exact issuer URL of the OIDC identity provider')
            ->addOption('subject', null, InputOption::VALUE_REQUIRED, 'Exact subject (sub) of the existing OIDC user');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $tenantName = trim((string) $input->getOption('tenant-name'));
        $tenantSlug = (string) $input->getOption('tenant-slug');
        $issuer = (string) $input->getOption('issuer');
        $subject = (string) $input->getOption('subject');

        if ($input->isInteractive()) {
            if ($issuer === '') {
                $issuer = (string) $io->ask('OIDC issuer URL');
            }
            if ($subject === '') {
                $subject = (string) $io->ask('OIDC subject (sub)');
            }
        }

        if ($tenantName === '' || mb_strlen($tenantName) > 160) {
            $io->error('The tenant name must contain between 1 and 160 characters.');

            return Command::INVALID;
        }

        if (mb_strlen($tenantSlug) > 80 || preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $tenantSlug) !== 1) {
            $io->error('The tenant slug must contain lowercase letters, digits and single hyphens only.');

            return Command::INVALID;
        }

        $issuerParts = parse_url($issuer);
        if (filter_var($issuer, FILTER_VALIDATE_URL) === false || !is_array($issuerParts) || !in_array($issuerParts['scheme'] ?? null, ['http', 'https'], true) || strlen($issuer) > 255) {
            $io->error('The issuer must be a valid HTTP(S) URL of the configured OIDC provider.');

            return Command::INVALID;
        }

        if ($subject === '' || strlen($subject) > 255) {
            $io->error('The OIDC subject must contain between 1 and 255 characters.');

            return Command::INVALID;
        }

        $connection = $this->entityManager->getConnection();
        if (!$connection->createSchemaManager()->tablesExist(['tenant', 'identity_account', 'tenant_account', 'tenant_account_role', 'tenant_settings'])) {
            $io->error('The identity schema is not installed. Review the target database, then run the reviewed Doctrine migrations before provisioning.');

            return Command::FAILURE;
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $timestamp = $now->format('Y-m-d H:i:s.u');
        $tenantId = Uuid::v7();
        $tenantAccountId = Uuid::v7();
        $roleId = Uuid::v7();
        $accountId = null;

        try {
            $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($tenantName, $tenantSlug, $issuer, $subject, $now, $timestamp, $tenantId, $tenantAccountId, $roleId, &$accountId): void {
                $connection = $entityManager->getConnection();
                if ($connection->fetchOne('SELECT id FROM tenant WHERE slug = ?', [$tenantSlug]) !== false) {
                    throw new RuntimeException('That tenant slug already exists. This bootstrap only creates a new club; it does not grant roles to an existing one.');
                }

                $connection->insert('tenant', [
                    'id' => $tenantId->toBinary(),
                    'slug' => $tenantSlug,
                    'name' => $tenantName,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $connection->insert('tenant_settings', [
                    'id' => Uuid::v7()->toBinary(),
                    'tenant_id' => $tenantId->toBinary(),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $existingAccount = $connection->fetchAssociative(
                    'SELECT id, issuer, subject FROM identity_account WHERE issuer = ? AND subject = ?',
                    [$issuer, $subject],
                );
                if ($existingAccount === false) {
                    $user = new User($issuer, $subject, $now);
                    $entityManager->persist($user);
                    $entityManager->flush();
                    $accountId = $user->getId();
                } else {
                    if ($existingAccount['issuer'] !== $issuer || $existingAccount['subject'] !== $subject) {
                        throw new RuntimeException(
                            'An existing OIDC account matches only because of the database collation; refusing to grant a role to a different identity.',
                        );
                    }

                    if (!is_string($existingAccount['id'])) {
                        throw new RuntimeException('The existing OIDC account identifier has an unexpected database representation.');
                    }

                    $accountId = Uuid::fromBinary($existingAccount['id']);
                }

                $connection->insert('tenant_account', [
                    'id' => $tenantAccountId->toBinary(),
                    'tenant_id' => $tenantId->toBinary(),
                    'account_id' => $accountId->toBinary(),
                    'status' => 'active',
                    'valid_from' => $now->format('Y-m-d'),
                    'valid_to' => null,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                $connection->insert('tenant_account_role', [
                    'id' => $roleId->toBinary(),
                    'tenant_id' => $tenantId->toBinary(),
                    'account_id' => $accountId->toBinary(),
                    'role_code' => self::ROLE_CODE,
                    'valid_from' => $now->format('Y-m-d'),
                    'valid_to' => null,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]);

                if (!$accountId instanceof Uuid) {
                    throw new RuntimeException('The OIDC account was not created or resolved.');
                }

                $this->auditEventRecorder->recordRoleGrant($tenantId, $accountId, self::ROLE_CODE, $now);
            });
        } catch (RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        if (!$accountId instanceof Uuid) {
            throw new RuntimeException('The OIDC account was not created or resolved.');
        }

        $io->success([
            'New club and tenant-scoped club-admin grant created.',
            'Tenant ID: '.$tenantId->toRfc4122(),
            'Account ID: '.$accountId->toRfc4122(),
            'No password was created; interactive sign-in requires the configured OIDC provider.',
        ]);

        return Command::SUCCESS;
    }
}
