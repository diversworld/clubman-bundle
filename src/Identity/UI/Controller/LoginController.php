<?php

declare(strict_types=1);

namespace App\Identity\UI\Controller;

use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use App\Identity\Infrastructure\Security\OidcAuthorizationFlow;
use App\Identity\Infrastructure\Security\OidcConfiguration;

final class LoginController extends AbstractController
{
    #[Route('/', name: 'app_root', methods: ['GET'])]
    public function home(): RedirectResponse
    {
        return $this->redirectToRoute('app_login');
    }

    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils, OidcConfiguration $configuration): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
            'showPasswordForm' => in_array($this->getParameter('kernel.environment'), ['dev', 'test'], true),
            'oidcEnabled' => $configuration->isEnabled(),
        ]);
    }

    #[Route('/login/oidc', name: 'app_oidc_login', methods: ['GET'])]
    public function oidcLogin(Request $request, OidcConfiguration $configuration, OidcAuthorizationFlow $authorizationFlow): Response
    {
        if (!$configuration->isEnabled()) {
            throw $this->createNotFoundException();
        }

        return new RedirectResponse($authorizationFlow->start($request->getSession()));
    }

    #[Route('/login/oidc/callback', name: 'app_oidc_callback', methods: ['GET'])]
    public function oidcCallback(): Response
    {
        return new Response('', Response::HTTP_BAD_REQUEST);
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new LogicException('Logout is intercepted by the security firewall.');
    }
}
