<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\Roster;
use App\Entity\Assignment;
use App\Entity\Contact;
use App\Entity\Crew;
use App\Entity\Performance;
use App\Enum\Answer;
use App\Form\WorksType;
use App\Repository\AssignmentRepository;
use App\Security\Permission;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Who works at a performance. Whoever leads the crew decides that, and each person says whether they can come.
 *
 * A lead can answer for anybody: for somebody they phoned, and for people who work with the crew without an account.
 */
final class AssignmentController extends AppController
{
    public function __construct(
        private readonly AssignmentRepository $assignments,
        private readonly Roster $roster,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/performances/{id:performance}/people', name: 'app_performance_people', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    public function __invoke(Request $request, Performance $performance): Response
    {
        $crew = $this->crewOf($performance);
        $me = $this->currentUser();
        $people = $this->roster->of($crew);
        // Somebody who has left since can still be taken off.
        /** @var array<string, Assignment> $current */
        $current = [];
        foreach ($this->at($performance) as $assignment) {
            $id = $assignment->getPerson()->getId()->toRfc4122();
            $current[$id] = $assignment;
            $people[$id] ??= $assignment->getPerson();
        }

        $builder = $this->createFormBuilder();
        foreach ($people as $id => $person) {
            $builder->add($id, WorksType::class, [
                'person' => $person->getName(),
                'outside' => $person instanceof Contact,
                'data' => [
                    'works' => isset($current[$id]),
                    'task' => ($current[$id] ?? null)?->getTask(),
                    // Whoever puts themselves there has said yes.
                    'answer' => ($current[$id] ?? null)?->getAnswer() ?? ($person === $me ? Answer::Accepted : Answer::Asked),
                ],
            ]);
        }
        $form = $builder->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $now = $this->clock->now();
            foreach ($people as $id => $person) {
                /** @var array{works: bool, task: ?string, answer: ?Answer} $said */
                $said = $form->get($id)->getData();
                $assignment = $current[$id] ?? null;
                if (!$said['works']) {
                    if (null !== $assignment) {
                        $this->entityManager->remove($assignment);
                    }
                    continue;
                }
                $answer = $said['answer'] ?? Answer::Asked;
                if (null === $assignment) {
                    $assignment = new Assignment($performance, $crew, $person, $said['task']);
                    $this->entityManager->persist($assignment);
                    if (Answer::Asked !== $answer) {
                        $assignment->answerWith($answer, $me, $now);
                    }
                    continue;
                }
                $assignment->setTask($said['task']);
                if ($answer !== $assignment->getAnswer()) {
                    $assignment->answerWith($answer, $me, $now);
                }
            }
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_performance_show', ['id' => $performance->getId(), '_fragment' => 'people'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('calendar/people.html.twig', ['form' => $form, 'performance' => $performance, 'crew' => $crew]);
    }

    /**
     * One person on or off, or what they answered, from the menu in the calendar and from the buttons beside a name.
     * The menu gets back what the calendar then says.
     */
    #[Route('/performances/{id:performance}/people/{person}', name: 'app_performance_person', requirements: ['id' => Requirement::UUID, 'person' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function person(Request $request, Performance $performance, string $person, RecordPresenter $presenter): Response
    {
        $crew = $this->crewOf($performance);
        $me = $this->currentUser();
        $now = $this->clock->now();
        $current = array_find($this->at($performance), static fn (Assignment $assignment): bool => $assignment->getPerson()->getId()->toRfc4122() === $person);
        if (!$request->request->getBoolean('works')) {
            if (null !== $current) {
                $this->entityManager->remove($current);
            }
        } else {
            if (null === $current) {
                $who = $this->roster->of($crew)[$person] ?? throw $this->createNotFoundException();
                // Somebody taken off by mistake gets their task back.
                $task = mb_substr(trim($request->request->getString('task')), 0, Assignment::TASK_LENGTH);
                $current = new Assignment($performance, $crew, $who, '' === $task ? null : $task);
                $this->entityManager->persist($current);
                if ($who === $me) {
                    $current->answerWith(Answer::Accepted, $me, $now);
                }
            }
            $answer = Answer::tryFrom($request->request->getString('answer'));
            // Asking somebody who hasn't answered asks them once more: that is the reminder.
            if (null !== $answer && ($answer !== $current->getAnswer() || Answer::Asked === $answer)) {
                $current->answerWith($answer, $me, $now);
            }
        }
        $this->entityManager->flush();

        if (!\in_array('application/json', $request->getAcceptableContentTypes(), true)) {
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_performance_show', ['id' => $performance->getId(), '_fragment' => 'people'], Response::HTTP_SEE_OTHER);
        }
        $at = $this->at($performance);

        return new JsonResponse([
            'people' => $presenter->whoWorks($at),
            'mine' => array_any($at, static fn (Assignment $assignment): bool => $assignment->isFor($me) && !$assignment->isDeclined()),
            'working' => $presenter->working($at),
        ]);
    }

    /** Yes or no from the person who was asked, as often as they change their mind. */
    #[Route('/assignments/{id:assignment}/answer', name: 'app_assignment_answer', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function answer(Request $request, Assignment $assignment): Response
    {
        $performance = $assignment->getPerformance();
        $crew = $performance->getShow()->getCrew();
        // Only one's own, and only while the crew that asked keeps the show and its calendar.
        if (!$assignment->isFor($this->currentUser()) || $assignment->getCrew() !== $crew || !$crew->isCalendarEnabled() || !$this->isGranted(Permission::VIEW, $performance)) {
            throw $this->createNotFoundException();
        }
        $answer = Answer::tryFrom($request->request->getString('answer'));
        if (null === $answer || Answer::Asked === $answer) {
            throw new BadRequestHttpException('Yes or no.');
        }
        $assignment->answerWith($answer, $this->currentUser(), $this->clock->now(), $request->request->getString('reason'));
        $this->entityManager->flush();
        $this->addFlash('success', 'answer.thanks_'.$answer->value);

        return 'home' === $request->request->getString('back')
            ? $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER)
            : $this->redirectToRoute('app_performance_show', ['id' => $performance->getId()], Response::HTTP_SEE_OTHER);
    }

    /** @return list<Assignment> */
    private function at(Performance $performance): array
    {
        return $this->assignments->findAt([$performance])[$performance->getId()->toRfc4122()] ?? [];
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
