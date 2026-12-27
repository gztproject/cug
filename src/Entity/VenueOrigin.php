<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\Confidence;
use App\Repository\VenueOriginRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Under which name another installation or collection knows this venue, and what it says about
 * where its facts come from. A venue that came by way of others has one for each of them.
 *
 * The same record may be here twice, once for each crew that keeps a copy to itself. So it is
 * unique at one venue only, and nobody learns from a refusal that somebody else has it.
 */
#[ORM\Entity(repositoryClass: VenueOriginRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_origin_venue_record', fields: ['venue', 'sourceId', 'recordId'])]
#[ORM\Index(name: 'idx_origin_record', fields: ['recordId', 'sourceId'])]
class VenueOrigin implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 160)]
    private string $sourceName = '';

    #[ORM\Column(length: 10, nullable: true, enumType: Confidence::class)]
    private ?Confidence $confidence = null;

    /** When the source looked at its own sources. Says nothing about anybody having been there. */
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $checkedOn = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** @var list<string> addresses of pages */
    #[ORM\Column(type: 'json')]
    private array $sources = [];

    /** @var list<string> what has to be said wherever these facts are shown or passed on */
    #[ORM\Column(type: 'json')]
    private array $attribution = [];

    /** @var array<string, string> which space or item of ours each of theirs is, by id */
    #[ORM\Column(type: 'json')]
    private array $parts = [];

    /** When facts were last taken from it. Null when the two were only linked. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $importedAt = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'origins')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Venue $venue,
        #[ORM\Column(type: UuidType::NAME)]
        private Uuid $sourceId,
        #[ORM\Column(type: UuidType::NAME)]
        private Uuid $recordId,
    ) {
        // In order, also within one second: the first is the oldest.
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getSourceId(): Uuid
    {
        return $this->sourceId;
    }

    public function getRecordId(): Uuid
    {
        return $this->recordId;
    }

    public function getSourceName(): string
    {
        return $this->sourceName;
    }

    public function setSourceName(string $sourceName): void
    {
        $this->sourceName = $sourceName;
    }

    /**
     * Facts were taken from it. What it doesn't say this time stays as it was, and an attribution always stays,
     * because facts from before may still be here.
     *
     * @param list<string> $sources
     * @param list<string> $attribution
     */
    public function describe(?Confidence $confidence, ?\DateTimeImmutable $checkedOn, ?string $notes, array $sources, array $attribution, \DateTimeImmutable $importedAt): void
    {
        $this->confidence = $confidence ?? $this->confidence;
        // Doctrine compares objects, and the same day isn't a change.
        if (null !== $checkedOn && $this->checkedOn?->format('Y-m-d') !== $checkedOn->format('Y-m-d')) {
            $this->checkedOn = $checkedOn;
        }
        $this->notes = $notes ?? $this->notes;
        $this->sources = [] === $sources ? $this->sources : $sources;
        $this->attribution = array_values(array_unique([...$this->attribution, ...$attribution]));
        $this->importedAt = $importedAt;
    }

    public function getConfidence(): ?Confidence
    {
        return $this->confidence;
    }

    public function getCheckedOn(): ?\DateTimeImmutable
    {
        return $this->checkedOn;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    /** @return list<string> */
    public function getSources(): array
    {
        return $this->sources;
    }

    /** @return list<string> */
    public function getAttribution(): array
    {
        return $this->attribution;
    }

    /** @return array<string, string> */
    public function getParts(): array
    {
        return $this->parts;
    }

    /** @param array<string, string> $parts */
    public function setParts(array $parts): void
    {
        $this->parts = $parts;
    }

    public function getImportedAt(): ?\DateTimeImmutable
    {
        return $this->importedAt;
    }

    public function getActivityLabel(): string
    {
        return $this->venue->getName();
    }

    public function getActivityScope(): Scoped
    {
        return $this->venue;
    }
}
