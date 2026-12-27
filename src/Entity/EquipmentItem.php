<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\TrackedTrait;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Repository\EquipmentItemRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EquipmentItemRepository::class)]
class EquipmentItem implements Tracked, Archivable
{
    use ArchivableTrait;
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Space $space = null;

    /** Null when nobody has sorted it yet: it is older than the tree, or comes from a file without it. */
    #[ORM\Column(length: 20, nullable: true, enumType: EquipmentKind::class)]
    private ?EquipmentKind $kind = null;

    /** What it is more exactly, in the words of whoever wrote it down. */
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\Length(max: 80)]
    private ?string $category = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $manufacturer = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $model = '';

    #[ORM\Column]
    #[Assert\Range(min: 0, max: 100000)]
    private int $quantity = 1;

    #[ORM\Column(length: 160, nullable: true)]
    #[Assert\Length(max: 160)]
    private ?string $location = null;

    /** "condition" is a reserved word in SQL. */
    #[ORM\Column(name: 'item_condition', length: 10, enumType: EquipmentCondition::class)]
    private EquipmentCondition $condition = EquipmentCondition::Unknown;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 20000)]
    private ?string $remarks = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastCheckedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $lastCheckedBy = null;

    public function __construct(Venue $venue)
    {
        $this->id = Uuid::v7();
        $this->venue = $venue;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getSpace(): ?Space
    {
        return $this->space;
    }

    public function setSpace(?Space $space): static
    {
        $this->space = $space;

        return $this;
    }

    public function getKind(): ?EquipmentKind
    {
        return $this->kind;
    }

    public function setKind(?EquipmentKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    public function setCategory(?string $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getManufacturer(): ?string
    {
        return $this->manufacturer;
    }

    public function setManufacturer(?string $manufacturer): static
    {
        $this->manufacturer = $manufacturer;

        return $this;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function setModel(string $model): static
    {
        $this->model = $model;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): static
    {
        $this->location = $location;

        return $this;
    }

    public function getCondition(): EquipmentCondition
    {
        return $this->condition;
    }

    public function setCondition(EquipmentCondition $condition): static
    {
        $this->condition = $condition;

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

    public function getLastCheckedAt(): ?\DateTimeImmutable
    {
        return $this->lastCheckedAt;
    }

    public function getLastCheckedBy(): ?User
    {
        return $this->lastCheckedBy;
    }

    public function getFullName(): string
    {
        return trim($this->manufacturer.' '.$this->model);
    }

    public function markChecked(\DateTimeImmutable $at, User $by): void
    {
        $this->lastCheckedAt = $at;
        $this->lastCheckedBy = $by;
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %s', $this->venue->getName(), $this->getFullName());
    }

    public function getActivityScope(): Scoped
    {
        return $this->venue;
    }
}
