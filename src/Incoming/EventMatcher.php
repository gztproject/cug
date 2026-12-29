<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Calendar\SiteTime;
use App\Entity\Crew;
use App\Entity\IncomingEvent;
use App\Repository\IncomingEventRepository;
use App\Repository\PerformanceRepository;
use App\Repository\ShowRepository;
use App\Repository\VenueRepository;

/** Works out what incoming events are about, each time that somebody looks at them: a venue added a minute ago counts already. */
final readonly class EventMatcher
{
    public function __construct(
        private ShowRepository $shows,
        private VenueRepository $venues,
        private PerformanceRepository $performances,
        private IncomingEventRepository $events,
        private SiteTime $time,
    ) {
    }

    /**
     * @param list<IncomingEvent> $events
     *
     * @return array<string, Proposal> by the event's id
     */
    public function match(array $events): array
    {
        $proposals = [];
        $known = [];
        foreach ($events as $event) {
            $crew = $event->getCalendar()->getCrew();
            $known[$crew->getId()->toRfc4122()] ??= $this->knownTo($crew);
            $proposals[$event->getId()->toRfc4122()] = $known[$crew->getId()->toRfc4122()]->propose($event);
        }

        return $proposals;
    }

    private function knownTo(Crew $crew): CrewKnowledge
    {
        return new CrewKnowledge(
            $this->shows->findOfCrew($crew),
            $this->venues->findAllVisibleToCrew($crew),
            $this->performances->findOfCrewFrom($crew, $this->time->today()),
            $this->events->findConfirmed($crew),
        );
    }
}
