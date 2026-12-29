<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Repository\AssignmentRepository;
use App\Repository\ContactRepository;
use App\Repository\IncomingEventRepository;
use App\Repository\PerformanceRepository;
use App\Repository\VenueFeedbackRepository;
use App\Repository\VenueRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The first page: where the crew has to be next, what is near, and what waits for an answer. */
final class TodayController extends AppController
{
    private const int SHOWN = 6;

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function __invoke(
        PerformanceRepository $performances,
        AssignmentRepository $assignments,
        ContactRepository $contacts,
        VenueFeedbackRepository $feedback,
        VenueRepository $venues,
        IncomingEventRepository $incoming,
        SiteTime $time,
        ClockInterface $clock,
    ): Response {
        $user = $this->currentUser();
        $coming = $performances->findComing($user, $time->today(), self::SHOWN);
        $next = $coming[0] ?? null;
        $venue = $next?->getVenue();
        // Who works is for crews that use the calendar.
        $hasPeople = true === $next?->getShow()->getCrew()?->isCalendarEnabled();

        return $this->render('today/index.html.twig', [
            'today' => $time->today(),
            'next' => $next,
            'later' => \array_slice($coming, 1),
            'has_people' => $hasPeople,
            'people' => null !== $next && $hasPeople ? $assignments->findAt([$next])[$next->getId()->toRfc4122()] ?? [] : [],
            'contacts' => null === $venue ? [] : $contacts->findAt($venue, $user),
            'last_time' => null === $next ? null : $performances->findLastTroubleAt($next->getVenue(), $user, $next->getStartsOn() ?? $time->today()),
            'incoming' => $incoming->countWaiting($user->getLedCalendarCrews(), $time->today()),
            'reports' => $feedback->findOpenFor($user),
            'places' => $venues->findPlaces($user, $clock->now()),
        ]);
    }
}
