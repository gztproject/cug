<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Service\DatabaseUpdate;
use App\Service\TaskWatch;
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

        return self::answer($problem);
    }

    /**
     * For whoever watches the site from outside. Not a part of the check above, which the container is judged by:
     * a proxy would stop sending people to pages that work, because of notifications that don't.
     */
    #[Route('/healthz/tasks', name: 'app_health_tasks', methods: ['GET'])]
    public function tasks(TaskWatch $watch): Response
    {
        $last = $watch->lastRan();

        return self::answer($watch->isLate() ? (null === $last ? 'tasks have never run' : 'tasks last ran at '.$last->format(\DATE_ATOM)) : null);
    }

    private static function answer(?string $problem): Response
    {
        return new Response(($problem ?? 'ok')."\n", null === $problem ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain']);
    }
}
