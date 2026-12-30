<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Security\ForgottenPassword;
use App\Security\LocalLoginGuard;
use App\Security\Oidc\OidcSettings;
use App\Service\MailSender;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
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

    /**
     * A link by mail for whoever forgot their password. The answer is the same whether somebody has the address
     * or not, so that nobody learns here who has an account.
     */
    #[Route('/login/forgotten', name: 'app_login_forgotten', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('forgotten', methods: ['POST'])]
    public function forgotten(
        Request $request,
        LocalLoginGuard $localLogin,
        MailSender $mail,
        ForgottenPassword $forgotten,
        #[Target('login_link_asker.limiter')] RateLimiterFactoryInterface $askers,
    ): Response {
        // Without mail there is nothing to send, and without passwords nothing to forget.
        if (!$localLogin->isEnabled() || !$mail->isConfigured()) {
            throw $this->createNotFoundException();
        }
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_account', ['_fragment' => 'password']);
        }
        if ($request->isMethod('POST')) {
            if (!$askers->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
                $this->addFlash('error', 'login.forgotten_too_many');

                return $this->redirectToRoute('app_login_forgotten', status: Response::HTTP_SEE_OTHER);
            }
            $forgotten->send($request->request->getString('email'));
            $this->addFlash('success', 'login.forgotten_sent');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('security/forgotten.html.twig');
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

    /**
     * For whoever writes the address by hand or comes by a link. A plain visit signs nobody out, because any page
     * could send somebody on one. So the profile comes, where the button is, or the sign-in page for whoever is out
     * already. Its name is another one, so the firewall doesn't take it for signing out.
     */
    #[Route('/logout', name: 'app_logout_asked', methods: ['GET'])]
    public function logoutAsked(): Response
    {
        return $this->redirectToRoute(null === $this->getUser() ? 'app_login' : 'app_account');
    }
}
