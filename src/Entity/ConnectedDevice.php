<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** A phone that somebody signed in with an app. Its tokens change all the time; this stays the same until it is signed out. */
#[ORM\Entity]
class ConnectedDevice
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** The app's name as the consent page showed it. */
    #[ORM\Column(length: 128)]
    private string $app;

    /** What the phone calls itself, if it said so. */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $name;

    #[ORM\Column]
    private \DateTimeImmutable $connectedAt;

    #[ORM\Column]
    private \DateTimeImmutable $lastUsedAt;

    public function __construct(User $user, string $app, ?string $name, \DateTimeImmutable $at)
    {
        $this->id = Uuid::v7();
        $this->user = $user;
        $this->app = $app;
        $this->name = $name;
        $this->connectedAt = $at;
        $this->lastUsedAt = $at;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getApp(): string
    {
        return $this->app;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getConnectedAt(): \DateTimeImmutable
    {
        return $this->connectedAt;
    }

    public function getLastUsedAt(): \DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    /** To the nearest few minutes, so that not every request writes. */
    public function used(\DateTimeImmutable $at): void
    {
        if ($at > $this->lastUsedAt->modify('+5 minutes')) {
            $this->lastUsedAt = $at;
        }
    }
}
