<?php

declare(strict_types=1);

namespace App\Organisation\UI\Controller;

use App\Organisation\Application\OrganizationUnitScopeResolver;
use App\Shared\Tenant\Security\TenantAccessVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

final class OrganizationUnitPageController extends AbstractController
{
    #[Route(
        '/app/v/{clubId}/organisationseinheiten',
        name: 'club_organisationseinheiten',
        requirements: ['clubId' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'],
        methods: ['GET'],
    )]
    public function __invoke(string $clubId, OrganizationUnitScopeResolver $scopeResolver): Response
    {
        $user = $this->getUser();
        if (!$user instanceof UserInterface || !$this->isGranted(TenantAccessVoter::ORGANIZATION_UNITS_ACCESS, $clubId)) {
            throw $this->createAccessDeniedException();
        }

        $units = $scopeResolver->resolveForClub($clubId, $user);
        if ($units === null) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('organisation/units.html.twig', ['units' => $units]);
    }
}
