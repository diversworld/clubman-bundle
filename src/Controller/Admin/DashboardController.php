<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(
    routePath: '/app/v/{clubId}/admin',
    routeName: 'club_admin',
    routeOptions: ['requirements' => ['clubId' => '[0-9a-fA-F-]{36}']],
)]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Vereinsverwaltung')
            ->setTranslationDomain('messages');
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig');
    }

    public function configureMenuItems(): iterable
    {
        $clubId = $this->requestStack->getCurrentRequest()?->attributes->get('clubId');
        if (!is_string($clubId)) {
            throw new \LogicException('The active club ID is missing from the admin request.');
        }

        yield MenuItem::linkToRoute('Übersicht', 'fa fa-home', 'club_admin', ['clubId' => $clubId]);
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        return UserMenu::new()
            ->displayUserName()
            ->setName($user->getUserIdentifier())
            ->disableLogoutLink();
    }
}