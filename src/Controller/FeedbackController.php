<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Venue;
use App\Entity\VenueFeedback;
use App\Enum\FeedbackStatus;
use App\Form\FeedbackType;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** "Is this still current?" Anyone who can see a venue may answer; its keeper decides what to do about it. */
final class FeedbackController extends AppController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/venues/{id:venue}/still-current', name: 'app_feedback_current', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function stillCurrent(Venue $venue): Response
    {
        $this->entityManager->persist(VenueFeedback::stillCurrent($venue));
        $venue->markChecked($this->clock->now(), $this->currentUser());
        $this->entityManager->flush();
        $this->addFlash('success', 'feedback.thanks_current');

        return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/venues/{id:venue}/something-changed', name: 'app_feedback_changed', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function somethingChanged(Request $request, Venue $venue): Response
    {
        $feedback = VenueFeedback::somethingChanged($venue);
        $form = $this->createForm(FeedbackType::class, $feedback)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($feedback);
            $this->entityManager->flush();
            $this->addFlash('success', 'feedback.thanks_changed');

            return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('venue/feedback_form.html.twig', ['form' => $form, 'venue' => $venue]);
    }

    #[Route('/feedback/{id:feedback}/{decision}', name: 'app_feedback_resolve', requirements: ['id' => Requirement::UUID, 'decision' => 'accept|dismiss'], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'feedback')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function resolve(VenueFeedback $feedback, string $decision): Response
    {
        $venue = $feedback->getVenue();
        if (!$feedback->isOpen()) {
            $this->addFlash('error', 'feedback.already_settled');

            return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
        }

        $accepted = 'accept' === $decision;
        $feedback->resolve($accepted ? FeedbackStatus::Accepted : FeedbackStatus::Dismissed, $this->clock->now(), $this->currentUser());
        if ($accepted) {
            $venue->markChecked($this->clock->now(), $this->currentUser());
        }
        $this->entityManager->flush();
        $this->addFlash('success', $accepted ? 'feedback.accepted' : 'feedback.dismissed');

        return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
    }
}
