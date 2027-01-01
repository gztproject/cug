<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Entity\Space;
use App\Entity\Venue;
use App\Equipment\EquipmentTree;
use App\Form\BarsType;
use App\Form\SpaceType;
use App\Form\VenueType;
use App\Map\Place;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\EquipmentItemRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Repository\SeatingPlanRepository;
use App\Repository\VenueClaimRepository;
use App\Repository\VenueFeedbackRepository;
use App\Repository\VenueImportRepository;
use App\Repository\VenueOriginRepository;
use App\Repository\VenueRepository;
use App\Security\Permission;
use App\Service\ScopeGuard;
use App\Stage\Bar;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class VenueController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/venues', name: 'app_venue_index', methods: ['GET'])]
    public function index(VenueRepository $venues, VenueOriginRepository $origins, VenueImportRepository $imports, ClockInterface $clock, #[MapQueryParameter] int $page = 1, #[MapQueryParameter] bool $archived = false, #[MapQueryParameter] string $only = ''): Response
    {
        $page = max(1, min($page, 10000));
        // The archive is short, and has no parts.
        $part = !$archived && \in_array($only, VenueRepository::PARTS, true) ? $only : null;
        $found = $venues->findPage($this->currentUser(), $archived, $page, $part, $clock->now()->modify('-'.Venue::CHECK_AGAIN_AFTER));

        return $this->render('venue/index.html.twig', [
            'venues' => $shown = \array_slice($found, 0, VenueRepository::PAGE_SIZE),
            'uncertain' => $origins->findUncertain($shown),
            'page' => $page,
            'has_next' => \count($found) > VenueRepository::PAGE_SIZE,
            'archived' => $archived,
            'part' => $part,
            'parts' => VenueRepository::PARTS,
            'handed_in' => $archived ? 0 : $imports->countHandedIn($this->currentUser()),
        ]);
    }

    #[Route('/venues/new', name: 'app_venue_new', methods: ['GET', 'POST'])]
    public function new(Request $request, TranslatorInterface $translator, ClockInterface $clock): Response
    {
        $venue = new Venue($this->currentUser(), $this->defaultScope(everyone: true));
        $venue->getActiveSpaces()[0]->setName($translator->trans('space.default_name'));
        $form = $this->createForm(VenueType::class, $venue)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            // Whoever has just written it down needn't be asked whether it is still so.
            $venue->markChecked($clock->now(), $this->currentUser());
            $this->entityManager->persist($venue);
            $this->entityManager->flush();
            $this->addFlash('success', 'venue.created');

            return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('venue/form.html.twig', ['form' => $form, 'venue' => null]);
    }

    #[Route('/venues/{id:venue}', name: 'app_venue_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function show(
        Venue $venue,
        ContactRepository $contacts,
        EquipmentItemRepository $equipment,
        AttachmentRepository $attachments,
        PatchRepository $patches,
        SeatingPlanRepository $seating,
        PerformanceRepository $performances,
        VenueFeedbackRepository $feedback,
        VenueClaimRepository $claims,
        VenueRepository $venues,
        ClockInterface $clock,
        SiteTime $time,
    ): Response {
        $now = $clock->now();
        $place = null === $venue->getLatitude() ? null : Place::of($venue, $now);

        return $this->render('venue/show.html.twig', [
            'venue' => $venue,
            'due_for_check' => $venue->isDueForCheck($now),
            'contacts' => $contacts->findAt($venue, $this->currentUser()),
            'equipment' => EquipmentTree::of($equipment->findAtVenue($venue)),
            'patches' => $patches->findAtVenue($venue, $this->currentUser()),
            'seating' => $seating->findAtVenue($venue),
            'performances' => $time->split($performances->findAtVenue($venue, $this->currentUser())),
            'attachments' => $attachments->findAtVenue($venue, $this->currentUser()),
            'open_feedback' => $feedback->findOpen($venue),
            'open_claims' => $claims->findOpenOf($venue, $this->currentUser()),
            'can_claim' => $this->isGranted(Permission::CLAIM, $venue) && [] !== $claims->findCrewsToClaimFor($venue, $this->currentUser()),
            'place' => $place,
            'nearby' => $place?->nearest($venues->findPlacesAround($place, 60, $this->currentUser()), within: 60, limit: 5) ?? [],
        ]);
    }

    #[Route('/venues/{id:venue}/edit', name: 'app_venue_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function edit(Request $request, Venue $venue, ScopeGuard $scopeGuard, VenueFeedbackRepository $feedback, TranslatorInterface $translator): Response
    {
        $scope = $venue->getScope();
        $form = $this->createForm(VenueType::class, $venue)->handleRequest($request);
        if ($form->isSubmitted() && $form->has('scope') && !$scopeGuard->allows($venue, $scope)) {
            $form->get('scope')->addError(new FormError($translator->trans('venue.others_have_records', domain: 'validators')));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('venue/form.html.twig', ['form' => $form, 'venue' => $venue, 'open_feedback' => $feedback->findOpen($venue)]);
    }

    #[Route('/venues/{id:venue}/archived', name: 'app_venue_archived', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function archived(Venue $venue, EquipmentItemRepository $equipment, AttachmentRepository $attachments, PatchRepository $patches, SeatingPlanRepository $seating): Response
    {
        return $this->render('record/archived.html.twig', [
            'record' => $venue,
            'groups' => [
                ['title' => 'space.plural', 'type' => 'space', 'items' => $venue->getSpaces()->filter(static fn (Space $space): bool => $space->isArchived())],
                ['title' => 'patch.plural', 'type' => 'patch', 'items' => $patches->findAtVenue($venue, $this->currentUser(), archived: true)],
                ['title' => 'seating.plural', 'type' => 'seating', 'items' => $seating->findAtVenue($venue, archived: true)],
                ['title' => 'equipment.title', 'type' => 'equipment', 'items' => $equipment->findAtVenue($venue, archived: true)],
                ['title' => 'attachment.files_title', 'type' => 'file', 'items' => $attachments->findAtVenue($venue, $this->currentUser(), archived: true)],
            ],
        ]);
    }

    #[Route('/venues/{id:venue}/spaces/new', name: 'app_space_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function newSpace(Request $request, Venue $venue): Response
    {
        $space = new Space($venue);
        $form = $this->createForm(SpaceType::class, $space)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($space);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId(), '_fragment' => 'stage'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('venue/space_form.html.twig', ['form' => $form, 'venue' => $venue, 'space' => null]);
    }

    #[Route('/spaces/{id:space}/edit', name: 'app_space_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'space')]
    public function editSpace(Request $request, Space $space): Response
    {
        $venue = $space->getVenue();
        $form = $this->createForm(SpaceType::class, $space, ['with_name' => $venue->hasSeveralSpaces()])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId(), '_fragment' => 'stage'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('venue/space_form.html.twig', ['form' => $form, 'venue' => $venue, 'space' => $space]);
    }

    #[Route('/spaces/{id:space}/bars', name: 'app_space_bars', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'space')]
    public function bars(Request $request, Space $space, ValidatorInterface $validator): Response
    {
        $form = $this->createForm(BarsType::class, $space)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_venue_show', ['id' => $space->getVenue()->getId(), '_fragment' => 'stage'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('venue/bars_form.html.twig', ['form' => $form, 'venue' => $space->getVenue(), 'space' => $space, 'drawn' => $this->drawable($space, $validator)]);
    }

    /** Draws the bars that are typed so far. Saves nothing. */
    #[Route('/spaces/{id:space}/bars/preview', name: 'app_space_bars_preview', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'space')]
    public function barsPreview(Request $request, Space $space, ValidatorInterface $validator): Response
    {
        // A copy, so that what is typed never gets to the space itself.
        $typed = clone $space;
        $form = $this->createForm(BarsType::class, $typed)->handleRequest($request);
        if (!$form->isSubmitted()) {
            throw $this->createNotFoundException();
        }

        return $this->render('venue/_bars_preview.html.twig', ['space' => $this->drawable($typed, $validator)]);
    }

    /**
     * A space with the bars of this one that can be drawn. Half of a row is typed most of the time: a bar
     * without a name yet is drawn all the same, and one with a number that can't be is left out.
     */
    private function drawable(Space $space, ValidatorInterface $validator): Space
    {
        $drawn = clone $space;
        $drawn->setBars(array_filter($space->getBars(), static fn (Bar $bar): bool => !array_any(
            iterator_to_array($validator->validate($bar)),
            static fn (ConstraintViolationInterface $problem): bool => 'name' !== $problem->getPropertyPath(),
        )));

        return $drawn;
    }
}
