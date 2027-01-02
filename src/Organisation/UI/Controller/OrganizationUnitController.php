<?php

declare(strict_types=1);

namespace App\Organisation\UI\Controller;

use App\Organisation\Application\OrganizationUnitScopeResolver;
use App\Organisation\Application\ScopedOrganizationUnit;
use App\Shared\Tenant\Security\TenantAccessVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

final class OrganizationUnitController extends AbstractController
{
    #[Route(
        '/app/v/{clubId}/organization-units',
        name: 'club_organization_units',
        requirements: ['clubId' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'],
        methods: ['GET'],
    )]
    public function page(string $clubId, OrganizationUnitScopeResolver $scopeResolver): Response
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

    #[Route(
        '/api/v1/clubs/{clubId}/organization-units',
        name: 'api_v1_club_organization_units_show',
        requirements: ['clubId' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'],
        methods: ['GET'],
    )]
    public function __invoke(string $clubId, OrganizationUnitScopeResolver $scopeResolver): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof UserInterface) {
            return new JsonResponse(['error' => 'authentication_required'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        if (!$this->isGranted(TenantAccessVoter::ORGANIZATION_UNITS_ACCESS, $clubId)) {
            return new JsonResponse(['error' => 'access_denied'], JsonResponse::HTTP_FORBIDDEN);
        }

        $units = $scopeResolver->resolveForClub($clubId, $user);
        if ($units === null) {
            return new JsonResponse(['error' => 'access_denied'], JsonResponse::HTTP_FORBIDDEN);
        }

        return new JsonResponse([
            'units' => array_map(static fn (ScopedOrganizationUnit $unit): array => [
                'id' => $unit->id->toRfc4122(),
                'name' => $unit->name,
            ], $units),
        ]);
    }
}
