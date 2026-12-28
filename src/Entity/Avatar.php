<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Somebody's own picture: a small square in WebP. It has a table of its own so that it isn't loaded with
 * the user on every page, and it goes with them. User::getAvatarKey() tells whether there is one.
 */
#[ORM\Entity]
class Avatar
{
    #[ORM\Id]
    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** @var string|resource the database gives a stream */
    #[ORM\Column(type: Types::BLOB)]
    private $image;

    public function __construct(User $user, string $image)
    {
        $this->user = $user;
        $this->image = $image;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getImage(): string
    {
        return \is_string($this->image) ? $this->image : (string) stream_get_contents($this->image, offset: 0);
    }

    public function setImage(string $image): void
    {
        $this->image = $image;
    }
}
