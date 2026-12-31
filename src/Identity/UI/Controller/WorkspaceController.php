<?php

declare(strict_types=1);

namespace App\Identity\UI\Controller;

use App\Identity\Domain\User;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Uid\Uuid;

final class WorkspaceController extends AbstractController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/app', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $memberships = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT tenant.id, tenant.name, tenant.slug, tenant_settings.time_zone,
                   membership.valid_from AS membership_valid_from, membership.valid_to AS membership_valid_to,
                   role.valid_from AS role_valid_from, role.valid_to AS role_valid_to
            FROM tenant_account membership
            INNER JOIN tenant ON tenant.id = membership.tenant_id
            INNER JOIN tenant_account_role role
                ON role.tenant_id = membership.tenant_id AND role.account_id = membership.account_id
            LEFT JOIN tenant_settings ON tenant_settings.tenant_id = tenant.id
            WHERE membership.account_id = :account_id
              AND membership.status = 'active'
              AND role.role_code = 'club_admin'
            ORDER BY tenant.name, tenant.id
            SQL, ['account_id' => $user->getId()->toBinary()]);

        $clubs = [];
        foreach ($memberships as $membership) {
            try {
                $timeZone = new DateTimeZone(is_string($membership['time_zone']) ? $membership['time_zone'] : 'UTC');
            } catch (\Throwable) {
                continue;
            }

            $today = $this->clock->now()->setTimezone($timeZone)->format('Y-m-d');
            if (
                $membership['membership_valid_from'] > $today
                || ($membership['membership_valid_to'] !== null && $membership['membership_valid_to'] < $today)
                || $membership['role_valid_from'] > $today
                || ($membership['role_valid_to'] !== null && $membership['role_valid_to'] < $today)
            ) {
                continue;
            }

            $clubId = Uuid::fromBinary((string) $membership['id'])->toRfc4122();
            $clubs[] = [
                'name' => (string) $membership['name'],
                'slug' => (string) $membership['slug'],
                'url' => '/app/v/' . $clubId . '/admin',
            ];
        }

        return $this->render('identity/workspace.html.twig', ['clubs' => $clubs]);
    }
}
