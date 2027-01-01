<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VenueImportRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * An exchange file between the preview and the decision. Of those that somebody uploaded, each user has one, and it is
 * gone after a day. Those that Claude handed in wait side by side and longer. VenueImportRepository sees to both.
 */
#[ORM\Entity(repositoryClass: VenueImportRepository::class)]
class VenueImport
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        /** As it came. It is read again each time, so nothing here has to be trusted. */
        #[ORM\Column(type: 'text')]
        private string $content,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        /** The name of the app that brought it, such as "Claude". Null for a file that the user uploaded. */
        #[ORM\Column(length: 128, nullable: true)]
        private ?string $handedInBy = null,
        /** What the list of waiting ones calls it. */
        #[ORM\Column(length: 160, nullable: true)]
        private ?string $venueName = null,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getHandedInBy(): ?string
    {
        return $this->handedInBy;
    }

    public function getVenueName(): ?string
    {
        return $this->venueName;
    }

    public function waitsUntil(): \DateTimeImmutable
    {
        return $this->createdAt->modify('+'.(null === $this->handedInBy ? VenueImportRepository::UPLOAD_LIFETIME : VenueImportRepository::HAND_IN_LIFETIME));
    }
}
