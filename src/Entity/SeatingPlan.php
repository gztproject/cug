<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\TrackedTrait;
use App\Repository\SeatingPlanRepository;
use App\Seating\InvalidRows;
use App\Seating\RowReader;
use App\Seating\SeatingLayout;
use App\Seating\Section;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Where people sit in one space. A space can have several, for example with and without an orchestra pit. */
#[ORM\Entity(repositoryClass: SeatingPlanRepository::class)]
class SeatingPlan implements Tracked, Archivable
{
    use ArchivableTrait;
    use TrackedTrait;

    public const int MOST_SECTIONS = 60;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Space $space;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $remarks = null;

    /**
     * The parts of the auditorium as typed. Always read and saved as a whole, so they need no tables of their own.
     *
     * @var list<array<string, string>>
     */
    #[ORM\Column(type: 'json')]
    private array $sections = [];

    public function __construct(Space $space)
    {
        $this->id = Uuid::v7();
        $this->space = $space;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSpace(): Space
    {
        return $this->space;
    }

    public function getVenue(): Venue
    {
        return $this->space->getVenue();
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

    public function getRemarks(): ?string
    {
        return $this->remarks;
    }

    public function setRemarks(?string $remarks): static
    {
        $this->remarks = $remarks;

        return $this;
    }

    /** @return list<Section> */
    public function getSections(): array
    {
        return array_map(Section::fromArray(...), $this->sections);
    }

    /** @param array<Section> $sections */
    public function setSections(array $sections): static
    {
        $this->sections = array_values(array_map(static fn (Section $section): array => $section->toArray(), $sections));

        return $this;
    }

    /** @throws InvalidRows only for a plan that hasn't been checked yet */
    public function getLayout(): SeatingLayout
    {
        return SeatingLayout::of($this->getSections());
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        $names = array_map(static fn (Section $section): string => mb_strtolower(mb_trim($section->name)), $this->getSections());
        $twice = array_diff_key($names, array_unique($names));
        if ([] !== $twice) {
            $context->buildViolation('seating.section_twice', ['{{ name }}' => $this->getSections()[array_key_first($twice)]->name])->atPath('sections')->addViolation();
        }
        try {
            $count = $this->getLayout()->count();
        } catch (InvalidRows) {
            // The section says what is wrong with it.
            return;
        }
        if ($count > RowReader::MOST_SEATS) {
            $context->buildViolation('seating.too_many_seats', ['{{ limit }}' => (string) RowReader::MOST_SEATS])->atPath('sections')->addViolation();
        }
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %s', $this->getVenue()->getName(), $this->name);
    }

    public function getActivityScope(): Scoped
    {
        return $this->getVenue();
    }
}
