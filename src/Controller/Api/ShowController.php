<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Show;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\PerformanceRepository;
use App\Search\Search;
use App\Security\Permission;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ShowController extends ApiController
{
    #[Route('/api/v1/shows', name: 'api_shows', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Search::SHOWS, Show::class, $this->presenter->showInList(...));
    }

    #[Route('/api/v1/shows/{id:show}', name: 'api_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    public function show(Show $show, PerformanceRepository $performances, ContactRepository $contacts, AttachmentRepository $attachments): JsonResponse
    {
        $user = $this->currentUser();
        $visible = $performances->findOfShow($show, $user);

        return $this->answer($this->presenter->show($show, $contacts->findAt($show, $user), $visible, $attachments->findOfShow($show, $visible, $user)));
    }
}
