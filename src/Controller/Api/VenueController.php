<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\IdempotencyKeys;
use App\Api\Presenter;
use App\Api\ScopeReader;
use App\Entity\Venue;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Search\Search;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class VenueController extends ApiController
{
    public function __construct(
        EntityManagerInterface $entityManager,
        Presenter $presenter,
        Search $search,
        private readonly ContactRepository $contacts,
        private readonly PatchRepository $patches,
        private readonly PerformanceRepository $performances,
        private readonly AttachmentRepository $attachments,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($entityManager, $presenter, $search);
    }

    #[Route('/api/v1/venues', name: 'api_venues', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Search::VENUES, Venue::class, $this->presenter->venueInList(...));
    }

    /** Only the least a patch needs. The rest is filled in on the site. */
    #[Route('/api/v1/venues', name: 'api_venue_create', methods: ['POST'])]
    public function create(Request $request, IdempotencyKeys $keys, ScopeReader $scopes, ValidatorInterface $validator, TranslatorInterface $translator): JsonResponse
    {
        $user = $this->currentUser();
        [$id, $new] = $keys->once($request, $user, function () use ($request, $user, $scopes, $validator, $translator): Uuid {
            $fields = $request->getPayload();
            $venue = new Venue($user, $scopes->read($fields, $user, $this->defaultScope(everyone: true)));
            $venue->setName(trim($fields->getString('name')))
                ->setCity(trim($fields->getString('city')) ?: null)
                ->setCountry(strtoupper(trim($fields->getString('country'))) ?: null);
            $venue->getActiveSpaces()[0]->setName($translator->trans('space.default_name'));
            $venue->markChecked($this->clock->now(), $user);
            $this->refuseUnlessValid($validator->validate($venue));
            $this->entityManager->persist($venue);
            $this->entityManager->flush();

            return $venue->getId();
        });
        $venue = $this->entityManager->find(Venue::class, $id);
        if (null === $venue || !$this->isGranted(Permission::VIEW, $venue)) {
            throw $this->createNotFoundException();
        }
        $answer = $this->answer($this->details($venue), $new ? Response::HTTP_CREATED : Response::HTTP_OK);
        $answer->headers->set('Location', $this->generateUrl('api_venue', ['id' => $venue->getId()]));

        return $answer;
    }

    #[Route('/api/v1/venues/{id:venue}', name: 'api_venue', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function show(Venue $venue): JsonResponse
    {
        return $this->answer($this->details($venue));
    }

    /** @return array<string, mixed> */
    private function details(Venue $venue): array
    {
        $user = $this->currentUser();

        return $this->presenter->venue(
            $venue,
            $this->contacts->findAt($venue, $user),
            $this->patches->findAtVenue($venue, $user),
            $this->performances->findAtVenue($venue, $user),
            $this->attachments->findAtVenue($venue, $user),
        );
    }
}
