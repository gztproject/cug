<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EventState;
use App\Incoming\SourceEvent;
use App\Repository\IncomingEventRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One event in a shared calendar, as it is there now, and what whoever leads the crew decided about it.
 *
 * Nothing in it is part of the crew's own calendar. Confirming it makes a performance, and from then on
 * the two are only compared: the performance never changes on its own.
 */
#[ORM\Entity(repositoryClass: IncomingEventRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_incoming_event', fields: ['calendar', 'sourceKey'])]
#[ORM\Index(name: 'idx_incoming_event_state', fields: ['state'])]
class IncomingEvent
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ExternalCalendar $calendar;

    /** Stays the same when the event moves to another day. */
    #[ORM\Column(length: 64)]
    private string $sourceKey;

    /** The same for all events of one that repeats. */
    #[ORM\Column(length: 64)]
    private string $seriesKey;

    #[ORM\Column(type: 'text')]
    private string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $location;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    /** Days and times are those of the site's time zone, as in a performance. */
    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $startsOn;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $endsOn;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    private ?\DateTimeImmutable $startTime;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    private ?\DateTimeImmutable $endTime;

    #[ORM\Column(length: 10, enumType: EventState::class)]
    private EventState $state = EventState::New;

    /** @var array<string, ?string> what it said when it was confirmed */
    #[ORM\Column(options: ['default' => '{}'])]
    private array $confirmed = [];

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Performance $performance = null;

    #[ORM\Column]
    private \DateTimeImmutable $firstSeenAt;

    /** When the people who decide were told that it waits, see App\Push\IncomingNews. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $announcedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $decidedBy = null;

    public function __construct(ExternalCalendar $calendar, SourceEvent $source, \DateTimeImmutable $now)
    {
        $this->id = Uuid::v7();
        $this->calendar = $calendar;
        $this->sourceKey = $source->key;
        $this->seriesKey = $source->series;
        $this->firstSeenAt = $now;
        $this->copy($source);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCalendar(): ExternalCalendar
    {
        return $this->calendar;
    }

    public function getSourceKey(): string
    {
        return $this->sourceKey;
    }

    public function getSeriesKey(): string
    {
        return $this->seriesKey;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getStartsOn(): \DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function getEndsOn(): ?\DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function getLastDay(): \DateTimeImmutable
    {
        return $this->endsOn ?? $this->startsOn;
    }

    public function getStartTime(): ?\DateTimeImmutable
    {
        return $this->startTime;
    }

    public function getEndTime(): ?\DateTimeImmutable
    {
        return $this->endTime;
    }

    public function getState(): EventState
    {
        return $this->state;
    }

    public function getPerformance(): ?Performance
    {
        return $this->performance;
    }

    public function getFirstSeenAt(): \DateTimeImmutable
    {
        return $this->firstSeenAt;
    }

    public function getAnnouncedAt(): ?\DateTimeImmutable
    {
        return $this->announcedAt;
    }

    public function markAnnounced(\DateTimeImmutable $at): void
    {
        $this->announcedAt = $at;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getDecidedBy(): ?User
    {
        return $this->decidedBy;
    }

    /** The calendar was read again and still has it. */
    public function update(SourceEvent $source): void
    {
        $this->copy($source);
        if ($this->isFollowed()) {
            $this->moveOn([] === $this->getChanges() ? EventState::Accepted : EventState::Changed);
        }
    }

    /** The calendar was read again and doesn't have it any more. */
    public function markGone(): void
    {
        if ($this->isFollowed()) {
            $this->moveOn(EventState::Gone);
        }
    }

    /** @return list<string> what is different from what was confirmed. The title isn't: it names the show, and that has been chosen. */
    public function getChanges(): array
    {
        if ([] === $this->confirmed) {
            return [];
        }
        $now = $this->facts();

        return array_values(array_filter(['startsOn', 'endsOn', 'startTime', 'endTime', 'location'], fn (string $fact): bool => ($this->confirmed[$fact] ?? null) !== $now[$fact]));
    }

    /** What the calendar said when it was confirmed. */
    public function getConfirmed(string $fact): ?string
    {
        return $this->confirmed[$fact] ?? null;
    }

    public function accept(Performance $performance, User $by, \DateTimeImmutable $at): void
    {
        $this->performance = $performance;
        $this->confirmed = $this->facts();
        $this->decide(EventState::Accepted, $by, $at);
    }

    /** The performance stays as it is, whatever the calendar says now. */
    public function keep(User $by, \DateTimeImmutable $at): void
    {
        $this->confirmed = $this->facts();
        $this->decide(EventState::Accepted, $by, $at);
    }

    /** @param ?User $by nobody when it repeats something that was rejected */
    public function reject(?User $by, \DateTimeImmutable $at): void
    {
        $this->decide(EventState::Rejected, $by, $at);
    }

    public function restore(\DateTimeImmutable $at): void
    {
        $this->state = EventState::New;
        $this->decidedAt = null;
        $this->decidedBy = null;
        // Whoever brings it back knows that it waits.
        $this->announcedAt = $at;
    }

    /** Whether the calendar still has a say. It has none once the performance was archived or deleted here. */
    private function isFollowed(): bool
    {
        return !\in_array($this->state, [EventState::New, EventState::Rejected], true) && null !== $this->performance && !$this->performance->isArchived();
    }

    private function moveOn(EventState $state): void
    {
        if ($state !== $this->state) {
            $this->state = $state;
            $this->announcedAt = null;
        }
    }

    private function decide(EventState $state, ?User $by, \DateTimeImmutable $at): void
    {
        $this->state = $state;
        $this->decidedBy = $by;
        $this->decidedAt = $at;
    }

    private function copy(SourceEvent $source): void
    {
        $this->title = $source->title;
        $this->location = $source->location;
        $this->description = $source->description;
        $this->startsOn = $source->startsOn;
        $this->endsOn = $source->endsOn;
        $this->startTime = $source->startTime;
        $this->endTime = $source->endTime;
    }

    /** @return array{title: string, location: ?string, startsOn: string, endsOn: ?string, startTime: ?string, endTime: ?string} */
    private function facts(): array
    {
        return [
            'title' => $this->title,
            'location' => $this->location,
            'startsOn' => $this->startsOn->format('Y-m-d'),
            'endsOn' => $this->endsOn?->format('Y-m-d'),
            'startTime' => $this->startTime?->format('H:i'),
            'endTime' => $this->endTime?->format('H:i'),
        ];
    }
}
