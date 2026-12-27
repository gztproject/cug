<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\ClaimStatus;
use App\Repository\VenueClaimRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** A crew says that a venue is theirs. An administrator of the site decides. */
#[ORM\Entity(repositoryClass: VenueClaimRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_claim_open', fields: ['venue', 'crew'], options: ['where' => "((status)::text = 'open'::text)"])]
class VenueClaim implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Crew $crew;

    /** How the administrator can tell that it is true. */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Assert\Length(max: 2000)]
    private ?string $note = null;

    #[ORM\Column(length: 10, enumType: ClaimStatus::class)]
    private ClaimStatus $status = ClaimStatus::Open;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $decidedBy = null;

    public function __construct(Venue $venue, Crew $crew)
    {
        $this->id = Uuid::v7();
        $this->venue = $venue;
        $this->crew = $crew;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getCrew(): Crew
    {
        return $this->crew;
    }

    public function setCrew(?Crew $crew): static
    {
        // The form always offers one, so an empty answer leaves the one it began with.
        $this->crew = $crew ?? $this->crew;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }

    public function getStatus(): ClaimStatus
    {
        return $this->status;
    }

    public function isOpen(): bool
    {
        return ClaimStatus::Open === $this->status;
    }

    /** Confirming makes the crew the owner, and the one that keeps the venue from now on. */
    public function decide(bool $confirmed, \DateTimeImmutable $at, User $by): void
    {
        if (!$this->isOpen()) {
            throw new \DomainException('This claim is already decided.');
        }
        $this->status = $confirmed ? ClaimStatus::Confirmed : ClaimStatus::Refused;
        $this->decidedAt = $at;
        $this->decidedBy = $by;
        if ($confirmed) {
            $this->venue->confirmOwner($this->crew, $at);
        }
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function getDecidedBy(): ?User
    {
        return $this->decidedBy;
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
