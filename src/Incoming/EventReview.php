<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Entity\IncomingEvent;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** What confirming an incoming event will store. It can be changed before that. */
final class EventReview
{
    /** The one that this is already, or that somebody has entered already. */
    public ?Performance $performance = null;

    public ?Show $show = null;

    #[Assert\Length(max: 160)]
    public ?string $newShow = null;

    /** Whether the new one is an event that happens once, mostly of others, and isn't added to the shows. */
    public bool $oneOff = false;

    public ?Space $space = null;

    #[Assert\Length(max: 160)]
    public ?string $newVenue = null;

    #[Assert\Length(max: 120)]
    public ?string $newVenueCity = null;

    /** Whether the new one is only the place of this performance, and isn't added to the venues. */
    public bool $once = false;

    /** The rest of what the calendar says about a new venue. Not asked for. */
    public ?NewVenue $venueDetails = null;

    #[Assert\NotNull(message: 'performance.date_missing')]
    public ?\DateTimeImmutable $startsOn = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'startsOn', message: 'performance.ends_before_start')]
    public ?\DateTimeImmutable $endsOn = null;

    public ?\DateTimeImmutable $callTime = null;

    #[Assert\GreaterThanOrEqual(propertyPath: 'callTime', message: 'performance.starts_before_call')]
    public ?\DateTimeImmutable $startTime = null;

    public ?\DateTimeImmutable $endTime = null;

    #[Assert\Length(max: 20000)]
    public ?string $notes = null;

    public static function of(IncomingEvent $event, Proposal $proposal): self
    {
        $review = new self();
        $own = $event->getPerformance();
        $review->performance = $own ?? $proposal->performance;
        $review->show = $review->performance?->getShow() ?? $proposal->show;
        $review->newShow = null === $review->show && '' !== $proposal->newShow ? $proposal->newShow : null;
        $review->oneOff = null !== $review->newShow && $proposal->oneOff;
        // One that isn't at a venue stays so, whatever the town suggests.
        $review->space = null === $review->performance ? $proposal->space : $review->performance->getSpace();
        if (null !== $review->performance) {
            $review->copy($review->performance);
        }
        foreach (['startsOn' => 'startsOn', 'endsOn' => 'endsOn', 'startTime' => $event->getCalendar()->isStartsWithCall() ? 'callTime' : 'startTime', 'endTime' => 'endTime'] as $fact => $field) {
            // Of a performance that was confirmed from here, only what has changed in the calendar since.
            // Of one that somebody entered by hand, only what they left open.
            if (null === $own ? null === $review->{$field} : \in_array($fact, $event->getChanges(), true)) {
                $review->{$field} = match ($fact) {
                    'startsOn' => $event->getStartsOn(),
                    'endsOn' => $event->getEndsOn(),
                    'startTime' => $event->getStartTime(),
                    'endTime' => $event->getEndTime(),
                };
            }
        }
        $moved = null !== $own && \in_array('location', $event->getChanges(), true);
        if ($moved) {
            $review->space = $proposal->space;
        }
        if (null === $own) {
            $review->notes ??= $event->getDescription();
        }
        if (null === $review->space) {
            // What isn't at a venue doesn't make one by moving either.
            $review->once = null !== $review->performance?->getPlaceName();
            $review->venueDetails = $proposal->newVenue;
            $review->newVenue = $proposal->newVenue?->name;
            $review->newVenueCity = $proposal->newVenue->city ?? $proposal->town;
            if ($review->once && !$moved) {
                [$review->newVenue, $review->newVenueCity] = [$review->performance?->getPlaceName(), null];
            }
        }

        return $review;
    }

    /** Whether it says where, at least as well as an address on a letter. "Krško" alone isn't enough for a new venue. */
    public function saysWhere(): bool
    {
        return null !== $this->space || ($this->once ? '' !== $this->placeName() : null !== $this->newVenue && null !== $this->newVenueCity);
    }

    /** The place of a performance that isn't at a venue: "Grajski trg, Ptuj". */
    public function placeName(): string
    {
        $town = $this->newVenueCity;

        return mb_substr(implode(', ', array_filter([$this->newVenue, null !== $town && false !== mb_stripos($this->newVenue ?? '', $town) ? null : $town])), 0, 160);
    }

    #[Assert\Callback]
    public function validateWhatAndWhere(ExecutionContextInterface $context): void
    {
        if ($this->oneOff && null === $this->newShow) {
            $context->buildViolation('event.title_missing')->atPath('newShow')->addViolation();
        } elseif (null === $this->show && null === $this->newShow) {
            $context->buildViolation('incoming.show_missing')->atPath('show')->addViolation();
        }
        if (null === $this->space && ($this->once ? '' === $this->placeName() : null === $this->newVenue)) {
            $context->buildViolation('performance.space_missing')->atPath('space')->addViolation();
        }
    }

    private function copy(Performance $performance): void
    {
        $this->startsOn = $performance->getStartsOn();
        $this->endsOn = $performance->getEndsOn();
        $this->callTime = $performance->getCallTime();
        $this->startTime = $performance->getStartTime();
        $this->endTime = $performance->getEndTime();
        $this->notes = $performance->getNotes();
    }
}
