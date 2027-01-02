<?php

declare(strict_types=1);

namespace App\Identity\UI\Controller;

use App\Identity\Domain\User;
use App\Shared\Tenant\Security\TenantAccessVoter;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Uid\Uuid;

final class WorkspaceController extends AbstractController
{
    public function __construct(
        private readonly Connection $connection,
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
            SELECT tenant.id, tenant.name
            FROM tenant_account AS membership
            INNER JOIN tenant ON tenant.id = membership.tenant_id
            WHERE membership.account_id = :account_id
              AND membership.status = 'active'
            ORDER BY tenant.name, tenant.id
            SQL, ['account_id' => $user->getId()->toBinary()]);

        $clubs = [];
        foreach ($memberships as $membership) {
            if (!is_string($membership['id'] ?? null) || !is_string($membership['name'] ?? null)) {
                continue;
            }

            $clubId = Uuid::fromBinary((string) $membership['id'])->toRfc4122();
            if ($this->isGranted(TenantAccessVoter::TENANT_ADMIN_ACCESS, $clubId)) {
                $url = $this->generateUrl('club_admin', ['clubId' => $clubId]);
                $accessLabel = 'Vereinsverwaltung öffnen';
            } elseif ($this->isGranted(TenantAccessVoter::ORGANIZATION_UNITS_ACCESS, $clubId)) {
                $url = $this->generateUrl('club_organization_units', ['clubId' => $clubId]);
                $accessLabel = 'Organisationseinheiten ansehen';
            } else {
                continue;
            }

            $clubs[] = [
                'name' => (string) $membership['name'],
                'accessLabel' => $accessLabel,
                'url' => $url,
            ];
        }

        return $this->render('identity/workspace.html.twig', ['clubs' => $clubs]);
    }
}
