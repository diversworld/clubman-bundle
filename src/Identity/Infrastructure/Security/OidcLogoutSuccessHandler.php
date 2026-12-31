<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\User;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final readonly class OidcLogoutSuccessHandler implements EventSubscriberInterface
{
    public function __construct(
        private OidcConfiguration $configuration,
        private OidcProviderClient $provider,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [LogoutEvent::class => ['onLogout', 128]];
    }

    public function onLogout(LogoutEvent $event): void
    {
        if ($this->configuration->isEnabled()) {
            try {
                $token = $event->getToken();
                $user = $token?->getUser();
                $logoutUri = $this->provider->createLogoutUri(
                    $user instanceof User ? $user->getProviderSessionId() : null,
                );
                if ($logoutUri !== null) {
                    $event->setResponse(new RedirectResponse($logoutUri));

                    return;
                }
            } catch (\Throwable $exception) {
                $this->logger->warning('OIDC provider logout could not be completed.', [
                    'exception' => $exception::class,
                ]);
            }
        }

        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_login')));
    }
}
