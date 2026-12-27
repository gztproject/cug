<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Security\LocalLoginGuard;
use App\Security\Oidc\OidcSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentication, LocalLoginGuard $localLogin, OidcSettings $oidc): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authentication->getLastUsername(),
            'error' => $authentication->getLastAuthenticationError(),
            'local_login' => $localLogin->isEnabled(),
            'oidc' => $oidc,
        ]);
    }

    #[Route('/login/link', name: 'app_login_link', methods: ['GET'])]
    public function loginLink(): never
    {
        throw new \LogicException('The login_link authenticator answers this.');
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('The firewall answers this.');
    }
}
