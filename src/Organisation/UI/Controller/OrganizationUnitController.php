<?php

declare(strict_types=1);

namespace App\Organisation\UI\Controller;

use App\Organisation\Application\OrganizationUnitScopeResolver;
use App\Organisation\Application\ScopedOrganizationUnit;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

final class OrganizationUnitController extends AbstractController
{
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
