<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Entity\IncomingEvent;
use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\EventState;
use App\Repository\IncomingEventRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * What whoever leads a crew decides about an incoming event.
 *
 * Every decision says what was on the page when it was made. If the calendar, the event or another
 * person has moved on since, nothing happens, and they see how it is now.
 */
final readonly class EventDecisions
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private IncomingEventRepository $events,
        private EventMatcher $matcher,
        private ValidatorInterface $validator,
        private ClockInterface $clock,
    ) {
    }

    /** What somebody sees when they decide, in a few letters. */
    public function seen(IncomingEvent $event, Proposal $proposal): string
    {
        $review = EventReview::of($event, $proposal);

        return hash('xxh128', json_encode([
            $event->getState(), $event->getTitle(), $event->getLocation(), $event->getDescription(),
            $event->getStartsOn()->format('Y-m-d'), $event->getEndsOn()?->format('Y-m-d'), $event->getStartTime()?->format('H:i'), $event->getEndTime()?->format('H:i'),
            $review->performance?->getId(), $review->show?->getId(), $review->newShow, $review->space?->getId(), $review->newVenue, $review->newVenueCity, $review->once, $review->oneOff,
        ], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Whether it can be confirmed as it is, or somebody has to say more first. */
    public function isReady(IncomingEvent $event, Proposal $proposal): bool
    {
        $review = EventReview::of($event, $proposal);

        return EventState::Gone !== $event->getState() && $review->saysWhere() && 0 === \count($this->validator->validate($review));
    }

    /** @return bool false when something has changed since */
    public function confirm(IncomingEvent $event, string $seen, User $by, ?EventReview $review = null): bool
    {
        return $this->decide($event, $seen, function (Proposal $proposal) use ($event, $by, $review): bool {
            if (null === $review ? !$this->isReady($event, $proposal) : \count($this->validator->validate($review)) > 0) {
                return false;
            }
            $this->store($event, $review ?? EventReview::of($event, $proposal), $by);

            return true;
        });
    }

    /** Not wanted, or, for one that was confirmed before: the performance stays as it is. */
    public function reject(IncomingEvent $event, string $seen, User $by): bool
    {
        return $this->decide($event, $seen, function () use ($event, $by): bool {
            match ($event->getState()) {
                EventState::New => $event->reject($by, $this->clock->now()),
                // Forgotten. If it ever comes back, it is new again.
                EventState::Gone => $this->entityManager->remove($event),
                default => $event->keep($by, $this->clock->now()),
            };

            return true;
        });
    }

    /** For one that is no longer in the calendar. It can be brought back from the archive. */
    public function archive(IncomingEvent $event, string $seen, User $by): bool
    {
        return $this->decide($event, $seen, function () use ($event): bool {
            if (EventState::Gone !== $event->getState()) {
                return false;
            }
            $event->getPerformance()?->archive($this->clock->now());
            $this->entityManager->remove($event);

            return true;
        });
    }

    /**
     * Everything new that is like this one: of the same series, or with the same title in the same calendar.
     *
     * @return int how many
     */
    public function rejectAlike(IncomingEvent $event, User $by): int
    {
        return $this->entityManager->wrapInTransaction(function () use ($event, $by): int {
            $this->entityManager->lock($event->getCalendar(), LockMode::PESSIMISTIC_WRITE);
            $rejected = 0;
            foreach (self::alike($event, $this->events->findOfCalendar($event->getCalendar())) as $one) {
                $one->reject($by, $this->clock->now());
                ++$rejected;
            }

            return $rejected;
        });
    }

    public function restore(IncomingEvent $event): void
    {
        $this->entityManager->wrapInTransaction(function () use ($event): void {
            $this->entityManager->lock($event->getCalendar(), LockMode::PESSIMISTIC_WRITE);
            if ($this->isStillThere($event) && EventState::Rejected === $event->getState()) {
                $event->restore($this->clock->now());
            }
        });
    }

    /**
     * @param iterable<IncomingEvent> $among
     *
     * @return list<IncomingEvent> with $event itself
     */
    public static function alike(IncomingEvent $event, iterable $among): array
    {
        $found = [];
        foreach ($among as $one) {
            if (EventState::New === $one->getState() && $one->getCalendar() === $event->getCalendar()
                && ($one->getSeriesKey() === $event->getSeriesKey() || ('' !== $event->getTitle() && $one->getTitle() === $event->getTitle()))) {
                $found[] = $one;
            }
        }

        return $found;
    }

    /** @param \Closure(Proposal): bool $act */
    private function decide(IncomingEvent $event, string $seen, \Closure $act): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($event, $seen, $act): bool {
            // One decision about a calendar at a time, and none while it is being read.
            $this->entityManager->lock($event->getCalendar(), LockMode::PESSIMISTIC_WRITE);
            if (!$this->isStillThere($event) || !$event->getState()->isWaiting()) {
                return false;
            }
            $proposal = $this->matcher->match([$event])[$event->getId()->toRfc4122()];

            return hash_equals($this->seen($event, $proposal), $seen) && $act($proposal);
        });
    }

    private function isStillThere(IncomingEvent $event): bool
    {
        try {
            $this->entityManager->refresh($event);

            return true;
        } catch (EntityNotFoundException) {
            // Taken out of the calendar while somebody was looking at it.
            return false;
        }
    }

    private function store(IncomingEvent $event, EventReview $review, User $by): void
    {
        $calendar = $event->getCalendar();
        $crew = $calendar->getCrew();
        $performance = $review->performance;
        if (null !== $performance && $performance !== $event->getPerformance() && ($review->oneOff || $performance->getShow() !== $review->show)) {
            // Somebody chose another show than that of the performance it was taken for, or none.
            $performance = null;
        }
        $show = $performance?->getShow() ?? ($review->oneOff ? null : $review->show);
        if (null === $show) {
            // Only for the crew. Whoever edits it can share it.
            $show = new Show($by, new Scope($crew, false), $review->oneOff)->setTitle((string) $review->newShow);
            $this->entityManager->persist($show);
        }
        if ($calendar->isOfOneShow() && null === $calendar->getShow()) {
            $calendar->setShow($show);
        }
        $space = $review->space;
        if (null === $space && !$review->once) {
            // Everybody sees it, as when somebody adds a venue by hand.
            $venue = new Venue($by, new Scope($crew, true))->setName((string) $review->newVenue)->setCity($review->newVenueCity);
            $details = $review->venueDetails;
            if (null !== $details && $details->city === $review->newVenueCity) {
                $venue->setAddress($details->address)->setPostalCode($details->postalCode)->setCountry($details->country);
            }
            $this->entityManager->persist($venue);
            $space = $venue->getActiveSpaces()[0];
        }
        $performance ??= new Performance($show, $space);
        if (null !== $space) {
            $performance->setPlaceName(null)->setPlaceAddress(null);
        } elseif ($performance->getPlaceName() !== $review->placeName()) {
            $details = $review->venueDetails;
            $performance->setPlaceName($review->placeName())->setPlaceAddress($details?->name === $review->newVenue && $details?->city === $review->newVenueCity ? $details?->addressLine() : null);
        }
        $performance->setSpace($space)
            ->setStartsOn($review->startsOn)
            ->setEndsOn($review->endsOn)
            ->setCallTime($review->callTime)
            ->setStartTime($review->startTime)
            ->setEndTime($review->endTime)
            ->setNotes($review->notes);
        $this->entityManager->persist($performance);
        $event->accept($performance, $by, $this->clock->now());
    }
}
