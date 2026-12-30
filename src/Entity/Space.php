<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\TrackedTrait;
use App\Stage\Bar;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity]
class Space implements Tracked, Archivable
{
    use ArchivableTrait;
    use TrackedTrait;
    public const int MOST_BARS = 150;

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

    /**
     * What lights hang or stand on, see App\Stage\Bar.
     *
     * @var list<array<string, mixed>>
     */
    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $bars = [];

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

    /** @return list<Bar> from the front of the house to the back wall, and the ones that nobody measured last */
    public function getBars(): array
    {
        return array_map(Bar::fromArray(...), $this->bars);
    }

    /** @param array<Bar> $bars */
    public function setBars(array $bars): static
    {
        $bars = array_values($bars);
        // In the order of a walk from the audience to the back wall. What was typed first stays first among equals.
        usort($bars, static fn (Bar $a, Bar $b): int => [null === $a->distance, $a->distance] <=> [null === $b->distance, $b->distance]);
        $this->bars = array_map(static fn (Bar $bar): array => $bar->toArray(), $bars);

        return $this;
    }

    public function findBar(?string $name): ?Bar
    {
        return null === $name ? null : array_find($this->getBars(), static fn (Bar $bar): bool => Bar::key($bar->name) === Bar::key($name));
    }

    /** A head of a patch says which bar it is on by its name. */
    #[Assert\Callback]
    public function validateBars(ExecutionContextInterface $context): void
    {
        $names = array_map(static fn (Bar $bar): string => Bar::key($bar->name), $this->getBars());
        $twice = array_diff_key($names, array_unique($names));
        if ([] !== $twice) {
            $context->buildViolation('bar.twice', ['{{ name }}' => $this->getBars()[array_key_first($twice)]->name])->atPath('bars')->addViolation();
        }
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
        ) || [] !== $this->bars;
    }
}
