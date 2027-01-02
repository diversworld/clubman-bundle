<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\User;
use App\Identity\UI\Controller\WorkspaceController;
use App\Shared\Tenant\Security\TenantAccessVoter;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

final class WorkspaceControllerTest extends TestCase
{
    public function testWorkspaceShowsOnlyTenantsWithCurrentAdminOrTrainerAccess(): void
    {
        $adminClubId = Uuid::v7();
        $trainerClubId = Uuid::v7();
        $deniedClubId = Uuid::v7();
        $user = new User('https://identity.example.test/', 'synthetic-workspace-user');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchAllAssociative')->willReturn([
            ['id' => $adminClubId->toBinary(), 'name' => 'Adminverein'],
            ['id' => $trainerClubId->toBinary(), 'name' => 'Trainingsverein'],
            ['id' => $deniedClubId->toBinary(), 'name' => 'Nicht freigegeben'],
        ]);

        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::exactly(5))->method('isGranted')->willReturnCallback(
            static fn (mixed $attribute, mixed $subject): bool => match ($attribute) {
                TenantAccessVoter::TENANT_ADMIN_ACCESS => $subject === $adminClubId->toRfc4122(),
                TenantAccessVoter::ORGANIZATION_UNITS_ACCESS => $subject === $trainerClubId->toRfc4122(),
                default => false,
            },
        );

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->expects(self::exactly(2))->method('generate')->willReturnCallback(
            static fn (string $route, array $parameters = []): string => match ($route) {
                'club_admin' => '/app/v/' . $parameters['clubId'] . '/admin',
                'club_organization_units' => '/app/v/' . $parameters['clubId'] . '/organization-units',
                default => throw new \LogicException('Unexpected workspace route.'),
            },
        );

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('identity/workspace.html.twig', [
            'clubs' => [
                [
                    'name' => 'Adminverein',
                    'accessLabel' => 'Vereinsverwaltung öffnen',
                    'url' => '/app/v/' . $adminClubId->toRfc4122() . '/admin',
                ],
                [
                    'name' => 'Trainingsverein',
                    'accessLabel' => 'Organisationseinheiten ansehen',
                    'url' => '/app/v/' . $trainerClubId->toRfc4122() . '/organization-units',
                ],
            ],
        ])->willReturn('authorized workspace');

        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn(new UsernamePasswordToken($user, 'main', []));
        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.token_storage', $tokenStorage);
        $container->set('router', $urlGenerator);
        $container->set('twig', $twig);

        $controller = new WorkspaceController($connection);
        $controller->setContainer($container);
        $response = $controller->index();

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('authorized workspace', $response->getContent());
    }
}
