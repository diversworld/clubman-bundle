<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\User;
use App\Identity\Infrastructure\Session\OidcApplicationSessionRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final readonly class OidcLogoutSuccessHandler implements EventSubscriberInterface
{
    public function __construct(
        private OidcConfiguration              $configuration,
        private OidcProviderClient             $provider,
        private OidcApplicationSessionRegistry $sessionRegistry,
        private UrlGeneratorInterface          $urlGenerator,
        private LoggerInterface                $logger,
    )
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [LogoutEvent::class => ['onLogout', 128]];
    }

    public function onLogout(LogoutEvent $event): void
    {
        try {
            $token = $event->getToken();
            $user = $token?->getUser();
            if ($user instanceof User) {
                $providerSessionId = $user->getProviderSessionId();
                $sessionBinding = $user->getSessionBinding();
                if ($providerSessionId !== null && $sessionBinding !== null) {
                    $this->sessionRegistry->revoke(
                        $user->getId(),
                        $user->getIssuer(),
                        $user->getSubject(),
                        $providerSessionId,
                        $sessionBinding,
                    );
                }

                if ($this->configuration->isEnabled()) {
                    $logoutUri = $this->provider->createLogoutUri($providerSessionId);
                    if ($logoutUri !== null) {
                        $event->setResponse(new RedirectResponse($logoutUri));

                        return;
                    }
                }
            } elseif ($this->configuration->isEnabled()) {
                $logoutUri = $this->provider->createLogoutUri(null);
                if ($logoutUri !== null) {
                    $event->setResponse(new RedirectResponse($logoutUri));

                    return;
                }
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('OIDC logout could not be completed.', [
                'exception' => $exception::class,
            ]);
        }

        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_login')));
    }
}
