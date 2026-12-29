<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Calendar\SiteTime;
use App\Entity\ExternalCalendar;
use App\Entity\IncomingEvent;
use App\Enum\CalendarProblem;
use App\Enum\EventState;
use App\Repository\ExternalCalendarRepository;
use App\Repository\IncomingEventRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/** Brings the incoming events of a shared calendar up to date with what is in it. It never touches the crew's own calendar. */
final readonly class CalendarSync
{
    /** In one go, so that notifications don't wait behind dozens of slow servers. */
    private const int AT_ONCE = 10;
    /** What was decided stays for a while, because it says which venue is meant by "KD". */
    private const string FORGET_AFTER = '-1 year';

    public function __construct(
        private ExternalCalendarRepository $calendars,
        private IncomingEventRepository $events,
        private CalendarAddress $address,
        private CalendarFetcher $fetcher,
        private CalendarReader $reader,
        private EntityManagerInterface $entityManager,
        private SiteTime $time,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function readDue(): void
    {
        foreach ($this->calendars->findDue($this->clock->now(), self::AT_ONCE) as $calendar) {
            $this->read($calendar);
        }
    }

    /** @return ?CalendarProblem why it didn't work */
    public function read(ExternalCalendar $calendar): ?CalendarProblem
    {
        $now = $this->clock->now();
        try {
            // Once a day from the beginning: with the days, other events of those that repeat come near.
            $isToday = $calendar->getLastReadAt()?->format('Y-m-d') === $now->format('Y-m-d');
            $fetched = $this->fetcher->fetch($this->address->of($calendar), $isToday && null === $calendar->getProblem() ? $calendar->getEtag() : null);
            if (null !== $fetched->contents) {
                $this->update($calendar, $this->reader->read($fetched->contents)['events']);
            }
            $calendar->markRead($now, $fetched->etag);
        } catch (CalendarUnreadable $unreadable) {
            if ($calendar->getProblem() !== $unreadable->problem) {
                $this->logger->warning('The shared calendar {id} can\'t be read: {problem}', ['id' => $calendar->getId()->toRfc4122(), 'problem' => $unreadable->problem->value]);
            }
            $calendar->markFailed($now, $unreadable->problem);
        }
        $this->entityManager->flush();

        return $calendar->getProblem();
    }

    /** @param list<SourceEvent> $source everything in it from today on */
    public function update(ExternalCalendar $calendar, array $source): void
    {
        $this->entityManager->wrapInTransaction(function () use ($calendar, $source): void {
            // Somebody may be confirming one of these events right now.
            $this->entityManager->lock($calendar, LockMode::PESSIMISTIC_WRITE);
            $known = $this->events->findOfCalendar($calendar);
            $now = $this->clock->now();
            $today = $this->time->today();
            $unwanted = self::unwantedSeries($known);
            foreach ($source as $one) {
                $event = $known[$one->key] ?? null;
                unset($known[$one->key]);
                if (null !== $event) {
                    $event->update($one);
                    continue;
                }
                $event = new IncomingEvent($calendar, $one, $now);
                if (isset($unwanted[$one->series])) {
                    $event->reject(null, $now);
                }
                $this->entityManager->persist($event);
            }
            foreach ($known as $event) {
                $isOver = $event->getLastDay() < $today;
                if (EventState::New === $event->getState() || ($isOver && $event->getLastDay() < $today->modify(self::FORGET_AFTER))) {
                    // Nobody has decided about it, or nobody will ever ask again.
                    $this->entityManager->remove($event);
                } elseif (!$isOver) {
                    $event->markGone();
                }
            }
        });
    }

    /**
     * Somebody who rejected the weekly meeting doesn't want to hear about the next one.
     *
     * @param array<string, IncomingEvent> $known
     *
     * @return array<string, true> by the key of the series
     */
    private static function unwantedSeries(array $known): array
    {
        $rejected = $others = [];
        foreach ($known as $event) {
            if (EventState::Rejected === $event->getState()) {
                $rejected[$event->getSeriesKey()] = true;
            } else {
                $others[$event->getSeriesKey()] = true;
            }
        }

        return array_diff_key($rejected, $others);
    }
}
