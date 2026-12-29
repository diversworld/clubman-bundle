<?php

declare(strict_types=1);

namespace App\Tests\Identity;

use App\Identity\Domain\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class UserTest extends TestCase
{
    public function testUserIdentityHasNoGlobalAdminRole(): void
    {
        $user = new User('https://identity.example.test', 'oidc-subject-1');

        self::assertInstanceOf(Uuid::class, $user->getId());
        self::assertSame($user->getId()->toRfc4122(), $user->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertSame('https://identity.example.test', $user->getIssuer());
        self::assertSame('oidc-subject-1', $user->getSubject());
    }

    public function testIssuerMustNotBeEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new User('', 'oidc-subject-1');
    }
}
