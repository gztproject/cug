<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Notice\NoticeChoices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** What somebody wants to be told, and how. Everybody decides that for themselves. */
final class NoticeController extends AppController
{
    #[Route('/account/notices', name: 'app_account_notices', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function __invoke(Request $request, NoticeChoices $choices, EntityManagerInterface $entityManager): Response
    {
        $user = $this->currentUser();
        $ticked = $request->request->all('notices');
        foreach ($choices->kindsFor($user) as $kind) {
            // Only what the page offered: a box that wasn't there says nothing by being empty.
            foreach ($choices->channels() as $channel) {
                $user->chooseNotice($kind, $channel, \is_array($ticked[$kind->value] ?? null) && isset($ticked[$kind->value][$channel->value]));
            }
        }
        $entityManager->flush();
        $this->addFlash('success', 'flash.saved');

        return $this->redirectToRoute('app_account', ['_fragment' => 'notices'], Response::HTTP_SEE_OTHER);
    }
}
