<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdminView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AdminViewController extends AppController
{
    #[Route('/account/administrator-view/{state}', name: 'app_admin_view', requirements: ['state' => 'on|off'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function __invoke(string $state, AdminView $adminView): Response
    {
        $adminView->switch('on' === $state);

        return $this->redirectToRoute('on' === $state ? 'app_crew_index' : 'app_home', status: Response::HTTP_SEE_OTHER);
    }
}
