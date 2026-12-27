<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Venue;
use App\Entity\VenueLink;
use App\Form\VenueLinkType;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Documents about a venue that are on somebody else's site. */
final class VenueLinkController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/venues/{id:venue}/links/new', name: 'app_venue_link_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function new(Request $request, Venue $venue): Response
    {
        return $this->handle($request, new VenueLink($venue), true);
    }

    #[Route('/venue-links/{id:link}/edit', name: 'app_venue_link_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'link')]
    public function edit(Request $request, VenueLink $link): Response
    {
        return $this->handle($request, $link, false);
    }

    #[Route('/venue-links/{id:link}/remove', name: 'app_venue_link_remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'link')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function remove(VenueLink $link): Response
    {
        $this->entityManager->remove($link);
        $this->entityManager->flush();
        $this->addFlash('success', 'link.removed');

        return $this->backTo($link->getVenue());
    }

    private function handle(Request $request, VenueLink $link, bool $new): Response
    {
        $form = $this->createForm(VenueLinkType::class, $link)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($link);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->backTo($link->getVenue());
        }

        return $this->render('venue/link_form.html.twig', ['form' => $form, 'link' => $link, 'is_new' => $new]);
    }

    private function backTo(Venue $venue): Response
    {
        return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId(), '_fragment' => 'links'], Response::HTTP_SEE_OTHER);
    }
}
