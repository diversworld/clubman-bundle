<?php

declare(strict_types=1);

namespace App\Identity\UI\Controller;

use App\Identity\Application\OidcBackchannelLogoutService;
use App\Identity\Infrastructure\Security\OidcConfiguration;
use Facile\JoseVerifier\Exception\InvalidTokenExceptionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Throwable;

final class OidcBackchannelLogoutController extends AbstractController
{
    #[Route('/login/oidc/backchannel-logout', name: 'app_oidc_backchannel_logout', methods: ['POST'])]
    public function __invoke(
        Request $request,
        OidcConfiguration $configuration,
        OidcBackchannelLogoutService $logoutService,
        LoggerInterface $logger,
    ): Response {
        if (!$configuration->isEnabled()) {
            throw $this->createNotFoundException();
        }

        $contentType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'), 2)[0]));
        if ($contentType !== 'application/x-www-form-urlencoded') {
            return new Response('', Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }
        if (strlen($request->getContent()) > 16384) {
            return new Response('', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }

        $logoutToken = $request->request->get('logout_token');
        if (!is_string($logoutToken) || $logoutToken === '' || strlen($logoutToken) > 12000) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        try {
            $logoutService->process($logoutToken);
        } catch (AuthenticationException|InvalidTokenExceptionInterface) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        } catch (Throwable $exception) {
            $logger->error('OIDC Back-Channel Logout processing failed.', ['exception_class' => $exception::class]);

            return new Response('', Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return new Response('', Response::HTTP_OK);
    }
}