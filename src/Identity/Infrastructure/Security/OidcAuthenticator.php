<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Session\OidcApplicationSessionRegistry;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Throwable;

final class OidcAuthenticator extends AbstractAuthenticator
{
    use TargetPathTrait;

    public function __construct(
        private readonly OidcAuthorizationFlow          $authorizationFlow,
        private readonly OidcConfiguration              $configuration,
        private readonly IdentityAccountUserProvider    $userProvider,
        private readonly OidcApplicationSessionRegistry $sessionRegistry,
        private readonly TokenStorageInterface          $tokenStorage,
        private readonly UrlGeneratorInterface          $urlGenerator,
    )
    {
    }

    public function supports(Request $request): ?bool
    {
        return $request->attributes->get('_route') === 'app_oidc_callback';
    }

    public function authenticate(Request $request): Passport
    {
        $identity = $this->authorizationFlow->complete($request->getSession(), $request->query->all());

        return new SelfValidatingPassport(new UserBadge($identity->subject, function (string $identifier) use ($identity): UserInterface {
            if ($identifier !== $identity->subject) {
                throw new CustomUserMessageAuthenticationException('Die Anmeldung konnte nicht sicher bestätigt werden.');
            }

            $user = $this->userProvider->loadUserByIssuerAndSubject($this->configuration->getIssuer(), $identity->subject);
            if (!$user instanceof User) {
                throw new CustomUserMessageAuthenticationException('Die Anmeldung konnte nicht sicher bestätigt werden.');
            }

            return $user->withProviderSessionId($identity->sessionId);
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $user = $token->getUser();
        if (!$user instanceof User || $user->getProviderSessionId() === null) {
            return $this->rejectAuthentication();
        }

        try {
            $sessionBinding = $this->sessionRegistry->register(
                $user->getId(),
                $user->getIssuer(),
                $user->getSubject(),
                $user->getProviderSessionId(),
                $request->getSession()->getId(),
            );
        } catch (Throwable) {
            return $this->rejectAuthentication();
        }
        $token->setUser($user->withSessionBinding($sessionBinding));
        $targetPath = $this->getTargetPath($request->getSession(), $firewallName);

        return new RedirectResponse($targetPath ?? $this->urlGenerator->generate('app_home'));
    }

    private function rejectAuthentication(): RedirectResponse
    {
        $this->tokenStorage->setToken(null);

        return new RedirectResponse($this->urlGenerator->generate('app_login', ['error' => 'oidc']));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new RedirectResponse($this->urlGenerator->generate('app_login', ['error' => 'oidc']));
    }
}
