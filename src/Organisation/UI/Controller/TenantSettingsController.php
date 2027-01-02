<?php

declare(strict_types=1);

namespace App\Organisation\UI\Controller;

use App\Organisation\Infrastructure\DBAL\TenantSettingsRepository;
use App\Shared\Tenant\Application\TenantContextResolver;
use App\Shared\Tenant\Security\TenantAccessVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

final class TenantSettingsController extends AbstractController
{
    #[Route(
        '/api/v1/clubs/{clubId}/settings',
        name: 'api_v1_club_settings_show',
        requirements: ['clubId' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}'],
        methods: ['GET'],
    )]
    public function __invoke(
        string $clubId,
        TenantContextResolver $tenantContextResolver,
        TenantSettingsRepository $tenantSettingsRepository,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof UserInterface) {
            return new JsonResponse(['error' => 'authentication_required'], JsonResponse::HTTP_UNAUTHORIZED);
        }

        if (!$this->isGranted(TenantAccessVoter::TENANT_ADMIN_ACCESS, $clubId)) {
            return new JsonResponse(['error' => 'access_denied'], JsonResponse::HTTP_FORBIDDEN);
        }

        $tenantContext = $tenantContextResolver->resolveForClub($clubId, $user);
        if ($tenantContext === null) {
            return new JsonResponse(['error' => 'access_denied'], JsonResponse::HTTP_FORBIDDEN);
        }

        $settings = $tenantSettingsRepository->findForTenant($tenantContext);
        if ($settings === null) {
            throw new \LogicException('The tenant settings record is missing.');
        }

        return new JsonResponse([
            'tenant' => [
                'id' => $tenantContext->tenantId->toRfc4122(),
                'slug' => $tenantContext->slug,
                'name' => $tenantContext->name,
            ],
            'settings' => [
                'timeZone' => $settings->timeZone,
                'currency' => $settings->currency,
                'fiscalYearStart' => $settings->fiscalYearStartMonth === null || $settings->fiscalYearStartDay === null
                    ? null
                    : ['month' => $settings->fiscalYearStartMonth, 'day' => $settings->fiscalYearStartDay],
            ],
        ]);
    }
}