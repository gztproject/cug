<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Repository\AssignmentRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Somebody of a crew works at a performance.
 *
 * It is the crew's own business and counts only while that crew keeps the show: if the show goes
 * to another crew, that one doesn't get to see who worked for the first.
 */
#[ORM\Entity(repositoryClass: AssignmentRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_assignment', fields: ['performance', 'crew', 'user'])]
class Assignment implements Tracked
{
    use TrackedTrait;

    public const int TASK_LENGTH = 80;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Performance $performance;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Crew $crew;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** What they do there, such as "light desk". */
    #[ORM\Column(length: self::TASK_LENGTH, nullable: true)]
    private ?string $task;

    /** When this person was told, or when it turned out that there was no need to, see App\Push\WorkNews. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $announcedAt = null;

    public function __construct(Performance $performance, Crew $crew, User $user, ?string $task = null)
    {
        $this->id = Uuid::v7();
        $this->performance = $performance;
        $this->crew = $crew;
        $this->user = $user;
        $this->task = $task;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPerformance(): Performance
    {
        return $this->performance;
    }

    public function getCrew(): Crew
    {
        return $this->crew;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getTask(): ?string
    {
        return $this->task;
    }

    public function setTask(?string $task): static
    {
        $this->task = $task;

        return $this;
    }

    public function getAnnouncedAt(): ?\DateTimeImmutable
    {
        return $this->announcedAt;
    }

    public function markAnnounced(\DateTimeImmutable $at): void
    {
        $this->announcedAt = $at;
    }

    /** Without the person's name. */
    public function getActivityLabel(): string
    {
        return $this->performance->getActivityLabel();
    }

    public function getActivityScope(): Scoped
    {
        return $this->performance->getShow();
    }
}
