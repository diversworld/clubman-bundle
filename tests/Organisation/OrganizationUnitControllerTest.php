<?php

declare(strict_types=1);

namespace App\Tests\Organisation;

use App\Identity\Domain\User;
use App\Organisation\Application\OrganizationUnitScopeResolver;
use App\Organisation\UI\Controller\OrganizationUnitController;
use App\Shared\Tenant\Security\TenantAccessVoter;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class OrganizationUnitControllerTest extends TestCase
{
    public function testOrganizationUnitPageDeniesMissingScopeBeforeLoadingUnits(): void
    {
        $clubId = '123e4567-e89b-12d3-a456-426614174000';
        $user = new User('https://identity.example.test/', 'synthetic-trainer');
        $authorizationChecker = $this->createMock(AuthorizationCheckerInterface::class);
        $authorizationChecker->expects(self::once())
            ->method('isGranted')
            ->with(TenantAccessVoter::ORGANIZATION_UNITS_ACCESS, $clubId)
            ->willReturn(false);
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $scopeResolver = new OrganizationUnitScopeResolver($connection, new MockClock());
        $tokenStorage = $this->createMock(TokenStorageInterface::class);
        $tokenStorage->method('getToken')->willReturn(new UsernamePasswordToken($user, 'main', []));

        $container = new ContainerBuilder();
        $container->set('security.authorization_checker', $authorizationChecker);
        $container->set('security.token_storage', $tokenStorage);

        $controller = new OrganizationUnitController();
        $controller->setContainer($container);

        $this->expectException(AccessDeniedException::class);
        $controller->page($clubId, $scopeResolver);
    }
}
