<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Assignment;
use App\Entity\Performance;
use App\Entity\User;
use App\Form\WorksType;
use App\Repository\AssignmentRepository;
use App\Repository\CrewMembershipRepository;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Who works at a performance. Whoever leads the crew decides that. */
final class AssignmentController extends AppController
{
    #[Route('/performances/{id:performance}/people', name: 'app_performance_people', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    public function __invoke(Request $request, Performance $performance, AssignmentRepository $assignments, CrewMembershipRepository $memberships, EntityManagerInterface $entityManager): Response
    {
        $crew = $performance->getShow()->getCrew();
        if (true !== $crew?->isCalendarEnabled()) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(Permission::MANAGE, $crew);

        /** @var array<string, User> $people */
        $people = [];
        foreach ($memberships->findIn($crew) as $membership) {
            if ($membership->getUser()->isActive()) {
                $people[$membership->getUser()->getId()->toRfc4122()] = $membership->getUser();
            }
        }
        // Somebody who has left since can still be taken off.
        /** @var array<string, Assignment> $current */
        $current = [];
        foreach ($assignments->findAt([$performance])[$performance->getId()->toRfc4122()] ?? [] as $assignment) {
            $current[$assignment->getUser()->getId()->toRfc4122()] = $assignment;
            $people[$assignment->getUser()->getId()->toRfc4122()] ??= $assignment->getUser();
        }

        $builder = $this->createFormBuilder();
        foreach ($people as $id => $user) {
            $builder->add($id, WorksType::class, [
                'person' => $user->getName(),
                'data' => ['works' => isset($current[$id]), 'task' => ($current[$id] ?? null)?->getTask()],
            ]);
        }
        $form = $builder->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($people as $id => $user) {
                /** @var array{works: bool, task: ?string} $answer */
                $answer = $form->get($id)->getData();
                $assignment = $current[$id] ?? null;
                if (!$answer['works']) {
                    if (null !== $assignment) {
                        $entityManager->remove($assignment);
                    }
                    continue;
                }
                $assignment ??= new Assignment($performance, $crew, $user);
                $assignment->setTask($answer['task']);
                $entityManager->persist($assignment);
            }
            $entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_performance_show', ['id' => $performance->getId(), '_fragment' => 'people'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('calendar/people.html.twig', ['form' => $form, 'performance' => $performance]);
    }
}
