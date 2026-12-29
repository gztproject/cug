<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Repository\UserRepository;
use App\Security\Oidc\OidcAuthenticator;
use App\Security\Oidc\OidcIdentityReader;
use App\Security\Oidc\OidcSettings;
use Doctrine\ORM\EntityManagerInterface;
use Drenso\OidcBundle\Exception\OidcException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class OidcController extends AppController
{
    public function __construct(
        private readonly OidcSettings $settings,
        private readonly OidcIdentityReader $identities,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/login/oidc', name: 'app_oidc_start', methods: ['GET'])]
    public function start(Request $request): Response
    {
        $request->getSession()->remove(OidcAuthenticator::LINK_INTENT);
        // The tick on the sign-in page. Without it nothing is asked of the provider that it wasn't asked before.
        $stay = $this->settings->remembers && $request->query->getBoolean('stay');
        $request->getSession()->set(OidcAuthenticator::STAY_INTENT, $stay);

        return $this->toProvider('app_login', $stay);
    }

    /**
     * Linking is only ever started by the signed-in user. The token keeps another site from
     * starting it, which could tie somebody else's identity to this account.
     */
    #[Route('/account/oidc/link', name: 'app_oidc_link', methods: ['GET'])]
    public function link(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('oidc_link', $request->query->getString('token'))) {
            throw $this->createAccessDeniedException();
        }
        $request->getSession()->set(OidcAuthenticator::LINK_INTENT, $this->currentUser()->getUserIdentifier());

        return $this->toProvider('app_account');
    }

    /** Reached only when linking: App\Security\Oidc\OidcAuthenticator answers sign-ins before this. */
    #[Route('/login/oidc/callback', name: 'app_oidc_callback', methods: ['GET'])]
    public function callback(Request $request, UserRepository $users): Response
    {
        $this->assertEnabled();
        $user = $this->currentUser();
        if ($request->getSession()->remove(OidcAuthenticator::LINK_INTENT) !== $user->getUserIdentifier()) {
            throw $this->createAccessDeniedException();
        }

        try {
            $identity = $this->identities->readCallback($request);
        } catch (AuthenticationException|OidcException|\UnexpectedValueException $exception) {
            $this->logger->warning('Linking an OIDC identity failed: {reason}', ['reason' => $exception->getMessage()]);
            $this->addFlash('error', 'login.oidc_failed');

            return $this->redirectToRoute('app_account');
        }

        $holder = $users->findByOidcIdentity($identity->issuer, $identity->subject);
        if (null !== $holder && !$holder->getId()->equals($user->getId())) {
            $this->addFlash('error', 'account.oidc_taken');

            return $this->redirectToRoute('app_account');
        }

        $user->linkOidc($identity->issuer, $identity->subject);
        $this->entityManager->flush();
        $this->addFlash('success', 'account.oidc_linked');

        return $this->redirectToRoute('app_account');
    }

    #[Route('/account/oidc/unlink', name: 'app_oidc_unlink', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function unlink(): Response
    {
        $user = $this->currentUser();
        if (null === $user->getPassword()) {
            // They would have no way left to sign in.
            $this->addFlash('error', 'account.oidc_only_way_in');
        } else {
            $user->unlinkOidc();
            $this->entityManager->flush();
            $this->addFlash('success', 'account.oidc_unlinked');
        }

        return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
    }

    private function toProvider(string $onFailure, bool $stay = false): Response
    {
        $this->assertEnabled();
        try {
            return $this->identities->startSignIn($stay);
        } catch (AuthenticationException|OidcException $exception) {
            $this->logger->error('The OIDC provider can\'t be used: {reason}', ['reason' => $exception->getMessage()]);
            $this->addFlash('error', 'login.oidc_unreachable');

            return $this->redirectToRoute($onFailure);
        }
    }

    private function assertEnabled(): void
    {
        if (!$this->settings->enabled) {
            throw $this->createNotFoundException();
        }
    }
}
