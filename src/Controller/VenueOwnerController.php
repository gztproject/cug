<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Venue;
use App\Entity\VenueClaim;
use App\Form\VenueClaimType;
use App\Repository\VenueClaimRepository;
use App\Security\AdminView;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Whose a venue is: a crew says so, an administrator of the site confirms it. */
final class VenueOwnerController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VenueClaimRepository $claims,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/venues/{id:venue}/claim', name: 'app_claim_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsGranted(Permission::CLAIM, subject: 'venue')]
    public function claim(Request $request, Venue $venue): Response
    {
        $crews = $this->claims->findCrewsToClaimFor($venue, $this->currentUser());
        if ([] === $crews) {
            // Already waiting. The venue's page says so.
            return $this->redirectToVenue($venue);
        }

        $claim = new VenueClaim($venue, $crews[0]);
        $form = $this->createForm(VenueClaimType::class, $claim, ['crews' => $crews])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($claim);
            $this->entityManager->flush();
            $this->addFlash('success', 'claim.sent');

            return $this->redirectToVenue($venue);
        }

        return $this->render('venue/claim.html.twig', ['form' => $form, 'venue' => $venue]);
    }

    #[Route('/venue-claims/{id:claim}/withdraw', name: 'app_claim_withdraw', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::MANAGE, subject: 'claim')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function withdraw(VenueClaim $claim): Response
    {
        if ($claim->isOpen()) {
            $this->entityManager->remove($claim);
            $this->entityManager->flush();
            $this->addFlash('success', 'claim.withdrawn');
        }

        return $this->redirectToVenue($claim->getVenue());
    }

    #[Route('/admin/venue-claims', name: 'app_claim_index', methods: ['GET'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    public function index(): Response
    {
        return $this->render('venue/claims.html.twig', ['claims' => $this->claims->findOpen()]);
    }

    #[Route('/venue-claims/{id:claim}/{decision}', name: 'app_claim_decide', requirements: ['id' => Requirement::UUID, 'decision' => 'confirm|refuse'], methods: ['POST'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function decide(VenueClaim $claim, string $decision): Response
    {
        $venue = $claim->getVenue();
        $confirmed = 'confirm' === $decision;
        if (!$claim->isOpen()) {
            $this->addFlash('error', 'claim.already_decided');
        } elseif ($confirmed && (!$venue->isVisibleToEveryone() || $venue->isArchived())) {
            $this->addFlash('error', 'claim.not_shared');
        } else {
            $now = $this->clock->now();
            $claim->decide($confirmed, $now, $this->currentUser());
            // A venue has one owner, so that answers the others too.
            foreach ($confirmed ? $this->claims->findOpen($venue) : [] as $other) {
                if ($other !== $claim) {
                    $other->decide(false, $now, $this->currentUser());
                }
            }
            $this->entityManager->flush();
            $this->addFlash('success', $confirmed ? 'claim.confirmed' : 'claim.refused');
        }

        return $this->redirectToRoute('app_claim_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/venues/{id:venue}/release', name: 'app_venue_release', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::RELEASE, subject: 'venue')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function release(Venue $venue): Response
    {
        $venue->releaseOwner();
        $this->entityManager->flush();
        $this->addFlash('success', 'claim.released');

        return $this->redirectToVenue($venue);
    }

    private function redirectToVenue(Venue $venue): Response
    {
        return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
    }
}
