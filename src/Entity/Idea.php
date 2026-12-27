<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** What somebody thought of while using CUG, for whoever runs or develops it. */
#[ORM\Entity]
class Idea
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    #[Assert\Length(max: 4000)]
    private string $message = '';

    /** The page it was sent from, without what was searched for there. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $page;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    public function __construct(?string $page, \DateTimeImmutable $at, ?User $by)
    {
        $this->id = Uuid::v7();
        $this->page = $page;
        $this->createdAt = $at;
        $this->createdBy = $by;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getPage(): ?string
    {
        return $this->page;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }
}
