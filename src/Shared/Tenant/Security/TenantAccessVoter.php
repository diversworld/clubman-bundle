<?php

declare(strict_types=1);

namespace App\Shared\Tenant\Security;

use App\Organisation\Application\OrganizationUnitScopeResolver;
use App\Shared\Tenant\Application\TenantContextResolver;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

final class TenantAccessVoter extends Voter
{
    public const string TENANT_ADMIN_ACCESS = 'TENANT_ADMIN_ACCESS';
    public const string ORGANIZATION_UNITS_ACCESS = 'TENANT_ORGANIZATION_UNITS_ACCESS';

    public function __construct(
        private readonly TenantContextResolver $tenantContextResolver,
        private readonly OrganizationUnitScopeResolver $organizationUnitScopeResolver,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return is_string($subject) && in_array($attribute, [
            self::TENANT_ADMIN_ACCESS,
            self::ORGANIZATION_UNITS_ACCESS,
        ], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof UserInterface || !is_string($subject)) {
            return false;
        }

        return match ($attribute) {
            self::TENANT_ADMIN_ACCESS => $this->tenantContextResolver->resolveForClub($subject, $user) !== null,
            self::ORGANIZATION_UNITS_ACCESS => $this->organizationUnitScopeResolver->resolveForClub($subject, $user) !== null,
            default => false,
        };
    }
}
