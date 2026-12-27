<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Assignment;
use App\Entity\Crew;
use App\Entity\Performance;
use App\Form\WorksType;
use App\Repository\AssignmentRepository;
use App\Repository\CrewMembershipRepository;
use App\Security\Permission;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Who works at a performance. Whoever leads the crew decides that. */
final class AssignmentController extends AppController
{
    #[Route('/performances/{id:performance}/people', name: 'app_performance_people', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    public function __invoke(Request $request, Performance $performance, AssignmentRepository $assignments, CrewMembershipRepository $memberships, EntityManagerInterface $entityManager): Response
    {
        $crew = $this->crewOf($performance);
        $people = $memberships->findPeople($crew);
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

    /** One person on or off, from the menu in the calendar. Answers with what the calendar then says. */
    #[Route('/performances/{id:performance}/people/{person}', name: 'app_performance_person', requirements: ['id' => Requirement::UUID, 'person' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function person(Request $request, Performance $performance, string $person, AssignmentRepository $assignments, CrewMembershipRepository $memberships, EntityManagerInterface $entityManager, RecordPresenter $presenter): JsonResponse
    {
        $crew = $this->crewOf($performance);
        $id = $performance->getId()->toRfc4122();
        $current = array_find($assignments->findAt([$performance])[$id] ?? [], static fn (Assignment $assignment): bool => $assignment->getUser()->getId()->toRfc4122() === $person);
        if (!$request->request->getBoolean('works')) {
            if (null !== $current) {
                $entityManager->remove($current);
            }
        } elseif (null === $current) {
            $user = $memberships->findPeople($crew)[$person] ?? throw $this->createNotFoundException();
            // Somebody taken off by mistake gets their task back.
            $task = mb_substr(trim($request->request->getString('task')), 0, Assignment::TASK_LENGTH);
            $entityManager->persist(new Assignment($performance, $crew, $user, '' === $task ? null : $task));
        }
        $entityManager->flush();
        $now = $assignments->findAt([$performance])[$id] ?? [];

        return new JsonResponse([
            'people' => $presenter->whoWorks($now),
            'mine' => array_any($now, fn (Assignment $assignment): bool => $assignment->getUser() === $this->currentUser()),
        ]);
    }

    private function crewOf(Performance $performance): Crew
    {
        $crew = $performance->getShow()->getCrew();
        if (true !== $crew?->isCalendarEnabled()) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(Permission::MANAGE, $crew);

        return $crew;
    }
}
