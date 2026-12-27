<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** What a contact does somewhere. Seen by whoever can see both the contact and the place. */
#[ORM\MappedSuperclass]
abstract class ContactLink implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?Contact $contact; // @phpstan-ignore doctrine.associationType (only null while the form is open)

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $role = null;

    protected function __construct(?Contact $contact)
    {
        $this->id = Uuid::v7();
        $this->contact = $contact;
    }

    public static function between(Venue|Show $place, ?Contact $contact = null): VenueContact|ShowContact
    {
        return $place instanceof Venue ? new VenueContact($place, $contact) : new ShowContact($place, $contact);
    }

    abstract public function getPlace(): Venue|Show;

    public function getId(): Uuid
    {
        return $this->id;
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
        return $this->getPlace();
    }
}
