<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Calendar\DateFormat;
use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\TrackedTrait;
use App\Enum\PerformanceStatus;
use App\Repository\PerformanceRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * One show in one space, on a day or a run of days. It is what connects shows and venues.
 *
 * Part of its show, so whoever may change the show may change it. It is seen by
 * whoever can see both the show and the venue. One that isn't at a venue says itself where it is,
 * and is seen by whoever can see the show.
 */
#[ORM\Entity(repositoryClass: PerformanceRepository::class)]
#[ORM\Index(name: 'idx_performance_starts_on', fields: ['startsOn'])]
class Performance implements Tracked, Archivable
{
    use ArchivableTrait {
        archive as private archiveItself;
        restore as private restoreItself;
    }
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Show $show;

    /** None for one that isn't at a venue. Then it has the name of a place instead, and never both. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Space $space;

    /** Somebody's garden, or a stage that stands for one evening: nothing to keep among the venues. */
    #[ORM\Column(length: 160, nullable: true)]
    #[Assert\Length(max: 160)]
    private ?string $placeName = null;

    /** Of that place, for the way there. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $placeAddress = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull(message: 'performance.date_missing')]
    private ?\DateTimeImmutable $startsOn = null; // @phpstan-ignore doctrine.columnType (the same)

    #[ORM\Column(length: 12, enumType: PerformanceStatus::class)]
    private PerformanceStatus $status = PerformanceStatus::Confirmed;

    /** The patch as it was used, if somebody noted it. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?PatchRevision $patchRevision = null;

    /** Only for a run of several days. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'startsOn', message: 'performance.ends_before_start')]
    private ?\DateTimeImmutable $endsOn = null;

    /** When the crew has to be there. Times are those of the site's time zone, APP_TIMEZONE. */
    #[ORM\Column(type: 'time_immutable', nullable: true)]
    private ?\DateTimeImmutable $callTime = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'callTime', message: 'performance.starts_before_call')]
    private ?\DateTimeImmutable $startTime = null;

    /** Earlier than the others means after midnight. */
    #[ORM\Column(type: 'time_immutable', nullable: true)]
    private ?\DateTimeImmutable $endTime = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $notes = null;

    /** What went wrong. Shown at the venue, where it helps whoever goes there next. */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $problems = null;

    public function __construct(Show $show, ?Space $space = null)
    {
        $this->id = Uuid::v7();
        $this->show = $show;
        $this->space = $space;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getShow(): Show
    {
        return $this->show;
    }

    public function getSpace(): ?Space
    {
        return $this->space;
    }

    /** A patch belongs to its space, so a performance that moves elsewhere loses it. */
    public function setSpace(?Space $space): static
    {
        $this->space = $space;
        if ($this->patchRevision?->getPatch()->getSpace() !== $space) {
            $this->patchRevision = null;
        }

        return $this;
    }

    /** None for one that isn't at a venue, see getPlaceName(). */
    public function getVenue(): ?Venue
    {
        return $this->space?->getVenue();
    }

    public function getPlaceName(): ?string
    {
        return $this->placeName;
    }

    public function setPlaceName(?string $placeName): static
    {
        $this->placeName = $placeName;

        return $this;
    }

    public function getPlaceAddress(): ?string
    {
        return $this->placeAddress;
    }

    public function setPlaceAddress(?string $placeAddress): static
    {
        $this->placeAddress = $placeAddress;

        return $this;
    }

    /** What the place is called, a venue or not. */
    public function getPlaceLabel(): string
    {
        return $this->space?->getVenue()->getName() ?? $this->placeName ?? '';
    }

    #[Assert\Callback]
    public function validatePlace(ExecutionContextInterface $context): void
    {
        if (null === $this->space && null === $this->placeName) {
            $context->buildViolation('performance.space_missing')->atPath('space')->addViolation();
        } elseif (null !== $this->space && (null !== $this->placeName || null !== $this->placeAddress)) {
            $context->buildViolation('performance.two_places')->atPath('placeName')->addViolation();
        }
    }

    public function getPatchRevision(): ?PatchRevision
    {
        return $this->patchRevision;
    }

    public function setPatchRevision(?PatchRevision $patchRevision): static
    {
        $this->patchRevision = $patchRevision;

        return $this;
    }

    #[Assert\Callback]
    public function validatePatch(ExecutionContextInterface $context): void
    {
        if (null !== $this->patchRevision && $this->patchRevision->getPatch()->getSpace() !== $this->space) {
            $context->buildViolation('performance.patch_elsewhere')->atPath('patchRevision')->addViolation();
        }
    }

    public function getStatus(): PerformanceStatus
    {
        return $this->status;
    }

    public function setStatus(PerformanceStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isCancelled(): bool
    {
        return PerformanceStatus::Cancelled === $this->status;
    }

    public function getStartsOn(): ?\DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function setStartsOn(?\DateTimeImmutable $startsOn): static
    {
        $this->startsOn = $startsOn;

        return $this;
    }

    public function getEndsOn(): ?\DateTimeImmutable
    {
        return $this->endsOn;
    }

    public function setEndsOn(?\DateTimeImmutable $endsOn): static
    {
        $this->endsOn = $endsOn;

        return $this;
    }

    /** Whether it goes on for more than a day. */
    public function isRun(): bool
    {
        return null !== $this->endsOn && $this->endsOn > $this->startsOn;
    }

    public function getCallTime(): ?\DateTimeImmutable
    {
        return $this->callTime;
    }

    public function setCallTime(?\DateTimeImmutable $callTime): static
    {
        $this->callTime = $callTime;

        return $this;
    }

    public function getStartTime(): ?\DateTimeImmutable
    {
        return $this->startTime;
    }

    public function setStartTime(?\DateTimeImmutable $startTime): static
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getEndTime(): ?\DateTimeImmutable
    {
        return $this->endTime;
    }

    public function setEndTime(?\DateTimeImmutable $endTime): static
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getProblems(): ?string
    {
        return $this->problems;
    }

    public function setProblems(?string $problems): static
    {
        $this->problems = $problems;

        return $this;
    }

    /** What happens only once goes as a whole. Otherwise its title would stay behind without a date. */
    public function archive(\DateTimeImmutable $at): void
    {
        $this->archiveItself($at);
        if ($this->show->isOneOff()) {
            $this->show->archive($at);
        }
    }

    public function restore(): void
    {
        $this->restoreItself();
        if ($this->show->isOneOff()) {
            $this->show->restore();
        }
    }

    /** Without the venue: that may be hidden from people who can see the show. */
    public function getActivityLabel(): string
    {
        return \sprintf('%s, %s', $this->show->getTitle(), $this->startsOn?->format(DateFormat::DAY));
    }

    public function getActivityScope(): Scoped
    {
        return $this->show;
    }
}
