<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\TrackedTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class Space implements Tracked, Archivable
{
    use ArchivableTrait;
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'spaces')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name;

    /** Metres. */
    #[ORM\Column(type: 'decimal', precision: 6, scale: 2, nullable: true)]
    #[Assert\Range(min: 0, max: 1000)]
    private ?string $stageWidth = null;

    #[ORM\Column(type: 'decimal', precision: 6, scale: 2, nullable: true)]
    #[Assert\Range(min: 0, max: 1000)]
    private ?string $stageDepth = null;

    #[ORM\Column(type: 'decimal', precision: 6, scale: 2, nullable: true)]
    #[Assert\Range(min: 0, max: 1000)]
    private ?string $stageHeight = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 0, max: 1000000)]
    private ?int $capacity = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $power = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $dmxPoints = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $rigging = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $remarks = null;

    public function __construct(Venue $venue, string $name = '')
    {
        $this->id = Uuid::v7();
        $this->venue = $venue;
        $this->name = $name;
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getStageWidth(): ?string
    {
        return $this->stageWidth;
    }

    public function setStageWidth(?string $stageWidth): static
    {
        $this->stageWidth = $stageWidth;

        return $this;
    }

    public function getStageDepth(): ?string
    {
        return $this->stageDepth;
    }

    public function setStageDepth(?string $stageDepth): static
    {
        $this->stageDepth = $stageDepth;

        return $this;
    }

    public function getStageHeight(): ?string
    {
        return $this->stageHeight;
    }

    public function setStageHeight(?string $stageHeight): static
    {
        $this->stageHeight = $stageHeight;

        return $this;
    }

    public function getCapacity(): ?int
    {
        return $this->capacity;
    }

    public function setCapacity(?int $capacity): static
    {
        $this->capacity = $capacity;

        return $this;
    }

    public function getPower(): ?string
    {
        return $this->power;
    }

    public function setPower(?string $power): static
    {
        $this->power = $power;

        return $this;
    }

    public function getDmxPoints(): ?string
    {
        return $this->dmxPoints;
    }

    public function setDmxPoints(?string $dmxPoints): static
    {
        $this->dmxPoints = $dmxPoints;

        return $this;
    }

    public function getRigging(): ?string
    {
        return $this->rigging;
    }

    public function setRigging(?string $rigging): static
    {
        $this->rigging = $rigging;

        return $this;
    }

    public function getRemarks(): ?string
    {
        return $this->remarks;
    }

    public function setRemarks(?string $remarks): static
    {
        $this->remarks = $remarks;

        return $this;
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %s', $this->venue->getName(), $this->name);
    }

    public function getActivityScope(): Scoped
    {
        return $this->venue;
    }

    /** Whether anybody has written anything about it yet, besides the name. */
    public function isDescribed(): bool
    {
        return array_any(
            [$this->stageWidth, $this->stageDepth, $this->stageHeight, $this->power, $this->dmxPoints, $this->rigging, $this->capacity, $this->remarks],
            static fn (mixed $fact): bool => null !== $fact && '' !== $fact,
        );
    }
}
