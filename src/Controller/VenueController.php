<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Space;
use App\Entity\Venue;
use App\Enum\AttachmentKind;
use App\Form\SpaceType;
use App\Form\VenueType;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\EquipmentItemRepository;
use App\Repository\VenueFeedbackRepository;
use App\Repository\VenueRepository;
use App\Security\Permission;
use App\Service\ScopeGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class VenueController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(VenueRepository $venues, #[MapQueryParameter] int $page = 1, #[MapQueryParameter] bool $archived = false): Response
    {
        $page = max(1, min($page, 10000));
        $found = $venues->findPage($this->currentUser(), $archived, $page);

        return $this->render('venue/index.html.twig', [
            'venues' => \array_slice($found, 0, VenueRepository::PAGE_SIZE),
            'page' => $page,
            'has_next' => \count($found) > VenueRepository::PAGE_SIZE,
            'archived' => $archived,
        ]);
    }

    #[Route('/venues/new', name: 'app_venue_new', methods: ['GET', 'POST'])]
    public function new(Request $request, TranslatorInterface $translator): Response
    {
        $venue = new Venue($this->currentUser(), $this->defaultScope(everyone: true));
        $venue->getActiveSpaces()[0]->setName($translator->trans('space.default_name'));
        $form = $this->createForm(VenueType::class, $venue)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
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
        VenueFeedbackRepository $feedback,
    ): Response {
        $photos = [];
        $files = [];
        foreach ($attachments->findAtVenue($venue, $this->currentUser()) as $attachment) {
            if (AttachmentKind::Photo === $attachment->getKind() && $attachment->getLatestRevision()->isImage()) {
                $photos[] = $attachment;
            } else {
                $files[] = $attachment;
            }
        }

        $equipmentByCategory = [];
        foreach ($equipment->findAtVenue($venue) as $item) {
            $equipmentByCategory[$item->getCategory()][] = $item;
        }

        return $this->render('venue/show.html.twig', [
            'venue' => $venue,
            'contacts' => $contacts->findAtVenue($venue, $this->currentUser()),
            'equipment' => $equipmentByCategory,
            'files' => $files,
            'photos' => $photos,
            'open_feedback' => $feedback->findOpen($venue),
        ]);
    }

    #[Route('/venues/{id:venue}/edit', name: 'app_venue_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function edit(Request $request, Venue $venue, ScopeGuard $scopeGuard, VenueFeedbackRepository $feedback, TranslatorInterface $translator): Response
    {
        $scope = $venue->getScope();
        $form = $this->createForm(VenueType::class, $venue)->handleRequest($request);
        if ($form->isSubmitted() && !$scopeGuard->allows($venue, $scope)) {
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
    public function archived(Venue $venue, EquipmentItemRepository $equipment, AttachmentRepository $attachments): Response
    {
        return $this->render('venue/archived.html.twig', [
            'venue' => $venue,
            'spaces' => $venue->getSpaces()->filter(static fn (Space $space): bool => $space->isArchived()),
            'equipment' => $equipment->findAtVenue($venue, archived: true),
            'attachments' => $attachments->findAtVenue($venue, $this->currentUser(), archived: true),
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
}
