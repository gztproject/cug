<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Service\Avatars;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Somebody uploads a picture on their own page, see AccountController. */
final class AvatarController extends AppController
{
    public function __construct(private readonly Avatars $avatars)
    {
    }

    /** For whoever is signed in. The key can't be guessed, and is only on pages where the name is. */
    #[Route('/people/{id}/picture/{key}', name: 'app_avatar', requirements: ['id' => Requirement::UUID, 'key' => '[0-9a-f]{16}'], methods: ['GET'])]
    public function show(string $id, string $key): Response
    {
        $response = new Response($this->avatars->find($id, $key) ?? throw $this->createNotFoundException(), headers: [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            // It is on every page. Without this the browser would ask for it each time.
            AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER => '1',
        ]);

        return $response->setPrivate()->setMaxAge(86400);
    }

    #[Route('/account/picture/remove', name: 'app_avatar_remove', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function remove(): Response
    {
        $this->avatars->remove($this->currentUser());
        $this->addFlash('success', 'account.picture_removed');

        return $this->redirectToRoute('app_account', status: Response::HTTP_SEE_OTHER);
    }
}
