<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Entity\Performance;
use App\Entity\User;
use App\Repository\AssignmentRepository;
use App\Repository\ContactRepository;
use App\Repository\IncomingEventRepository;
use App\Repository\PerformanceRepository;
use App\Repository\VenueFeedbackRepository;
use App\Repository\VenueImportRepository;
use App\Repository\VenueRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The first page: where the crew has to be next, what is near, and what waits for an answer. */
final class TodayController extends AppController
{
    private const int SHOWN = 6;
    private const int CHASED = 8;

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(
        PerformanceRepository $performances,
        AssignmentRepository $assignments,
        ContactRepository $contacts,
        VenueFeedbackRepository $feedback,
        VenueRepository $venues,
        IncomingEventRepository $incoming,
        VenueImportRepository $imports,
        SiteTime $time,
        ClockInterface $clock,
    ): Response {
        $user = $this->currentUser();
        $coming = $performances->findComing($user, $time->today(), self::SHOWN);
        // Where this person works comes first, even if the crew is somewhere else before that.
        $mine = $performances->findNextCallOf($user, $time->today());
        $next = $mine ?? array_find($coming, static fn (Performance $performance): bool => !$performance->isCancelled());
        $venue = $next?->getVenue();
        // Who works is for crews that use the calendar.
        $hasPeople = true === $next?->getShow()->getCrew()?->isCalendarEnabled();

        return $this->render('today/index.html.twig', [
            'today' => $time->today(),
            'next' => $next,
            'is_mine' => null !== $mine,
            'later' => array_values(array_filter($coming, static fn (Performance $performance): bool => $performance !== $next)),
            'has_people' => $hasPeople,
            'people' => null !== $next && $hasPeople ? $assignments->findAt([$next])[$next->getId()->toRfc4122()] ?? [] : [],
            'contacts' => null === $venue ? [] : $contacts->findAt($venue, $user),
            'last_time' => null === $next || null === $venue ? null : $performances->findLastTroubleAt($venue, $user, $next->getStartsOn() ?? $time->today()),
            // Where this person was put and hasn't said yet whether they can come.
            'asked' => $asked = $performances->findWaitingForAnswerOf($user, $time->today(), self::SHOWN),
            'asked_as' => $this->own($assignments->findAt($asked), $user),
            // For whoever leads a crew: who hasn't answered, and who can't.
            'chase' => $assignments->findToChase($user->getLedCalendarCrews(), $user, $time->today(), self::CHASED),
            // Somebody the crew entered before they had an account.
            'likely' => $contacts->findLikely($user),
            'incoming' => $incoming->countWaiting($user->getLedCalendarCrews(), $time->today()),
            'handed_in' => $imports->countHandedIn($user),
            'reports' => $feedback->findOpenFor($user),
            'places' => $venues->findPlaces($user, $clock->now()),
        ]);
    }

    /**
     * @param array<string, list<Assignment>> $assignments by the performance's id
     *
     * @return array<string, Assignment> this person's own, by the performance's id
     */
    private function own(array $assignments, User $user): array
    {
        $own = [];
        foreach ($assignments as $id => $people) {
            $mine = array_find($people, static fn (Assignment $assignment): bool => $assignment->isFor($user));
            if (null !== $mine) {
                $own[$id] = $mine;
            }
        }

        return $own;
    }
}
