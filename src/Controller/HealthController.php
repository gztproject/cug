<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Service\DatabaseUpdate;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    #[Route('/healthz', name: 'app_health', methods: ['GET'])]
    public function __invoke(DatabaseUpdate $update): Response
    {
        try {
            $problem = $update->isPending() ? 'database outdated' : null;
        } catch (Exception) {
            $problem = 'database unreachable';
        }

        return new Response(($problem ?? 'ok')."\n", null === $problem ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain']);
    }
}
