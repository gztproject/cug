<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** What a contact does at a venue. Seen by whoever can see both. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_venue_contact', fields: ['venue', 'contact'])]
#[UniqueEntity(fields: ['venue', 'contact'], message: 'venue_contact.exists')]
class VenueContact implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\ManyToOne(inversedBy: 'venueLinks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Contact $contact = null; // @phpstan-ignore doctrine.associationType (only null while the form is open)

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $role = null;

    public function __construct(Venue $venue, ?Contact $contact = null)
    {
        $this->id = Uuid::v7();
        $this->venue = $venue;
        $this->contact = $contact;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): Venue
    {
        return $this->venue;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): static
    {
        $this->contact = $contact;

        return $this;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(?string $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getActivityLabel(): ?string
    {
        return null;
    }

    public function getActivityScope(): Scoped
    {
        return $this->venue;
    }
}
