<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Form\ChangePasswordType;
use App\OAuth\DeviceRegistry;
use App\Repository\ContactRepository;
use App\Repository\VenueClaimRepository;
use App\Security\LocalLoginGuard;
use App\Security\Oidc\OidcSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;

final class AccountController extends AppController
{
    #[Route('/account', name: 'app_account', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $entityManager, OidcSettings $oidc, LocalLoginGuard $localLogin, Security $security, DeviceRegistry $devices, ContactRepository $contacts, VenueClaimRepository $claims): Response
    {
        $user = $this->currentUser();
        $form = null;
        if (null !== $user->getPassword()) {
            $form = $this->createForm(ChangePasswordType::class)->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $password = $form->get('new')->getData();
                \assert(\is_string($password));
                $user->setPasswordHash($hasher->hashPassword($user, $password));
                $entityManager->flush();
                $devices->disconnectAll($user);
                // Other sessions end as well, because the password they were opened with is gone. This one goes on,
                // and stays signed in for 30 days if it did before.
                $security->login($user, 'form_login', badges: $request->cookies->has('cug_remember') ? [new RememberMeBadge()->enable()] : []);
                $this->addFlash('success', 'account.password_changed');

                return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('account/show.html.twig', [
            'form' => $form,
            'devices' => $devices->devicesOf($user),
            'contacts' => $contacts->findOf($user, $user),
            'waiting_claims' => $user->isAdmin() ? $claims->countOpen() : 0,
            'oidc' => $oidc,
            'local_login' => $localLogin->isEnabled(),
        ]);
    }
}
