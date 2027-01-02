<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Shared\Tenant\Application\TenantContextResolver;
use App\Shared\Tenant\Security\TenantAccessVoter;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(
    routePath: '/app/v/{clubId}/admin',
    routeName: 'club_admin',
    routeOptions: ['requirements' => ['clubId' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}']],
)]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly TenantContextResolver $tenantContextResolver,
    ) {
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Vereinsverwaltung')
            ->setTranslationDomain('messages');
    }

    public function configureAssets(): Assets
    {
        return Assets::new()->addCssFile('styles/app.css');
    }

    public function index(): Response
    {
        $clubId = $this->requestStack->getCurrentRequest()?->attributes->get('clubId');
        $user = $this->getUser();
        if (!is_string($clubId) || !($user instanceof UserInterface)
            || !$this->isGranted(TenantAccessVoter::TENANT_ADMIN_ACCESS, $clubId)
        ) {
            throw new AccessDeniedException();
        }
        $tenant = $this->tenantContextResolver->resolveForClub($clubId, $user);
        if ($tenant === null) {
            throw new AccessDeniedException();
        }

        return $this->render('admin/dashboard.html.twig', ['tenant' => $tenant]);
    }

    public function configureMenuItems(): iterable
    {
        $clubId = $this->requestStack->getCurrentRequest()?->attributes->get('clubId');
        if (!is_string($clubId)) {
            throw new \LogicException('The active club ID is missing from the admin request.');
        }

        yield MenuItem::linkToUrl('Übersicht', 'fa fa-home', $this->generateUrl('club_admin', ['clubId' => $clubId]));

        if ($this->isGranted(TenantAccessVoter::ORGANIZATION_UNITS_ACCESS, $clubId)) {
            yield MenuItem::linkToUrl(
                'Meine Organisationseinheiten',
                'fa fa-sitemap',
                $this->generateUrl('club_organization_units', ['clubId' => $clubId]),
            );
        }

        yield MenuItem::linkToUrl(
            'Vereinsauswahl und Abmeldung',
            'fa fa-exchange',
            $this->generateUrl('app_home'),
        );
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()
            ->displayUserName()
            ->setName($user->getUserIdentifier())
            ->disableLogoutLink();
    }
}
