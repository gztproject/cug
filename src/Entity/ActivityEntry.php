<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ActivityAction;
use App\Repository\ActivityEntryRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Who did what, and when. Holds the names of changed fields, never their values,
 * and a label only for records that everyone may see.
 */
#[ORM\Entity(repositoryClass: ActivityEntryRepository::class)]
#[ORM\Index(name: 'idx_activity_occurred', fields: ['occurredAt'])]
class ActivityEntry
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /** @param list<string> $changedFields */
    public function __construct(
        #[ORM\Column]
        private \DateTimeImmutable $occurredAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?User $actor,
        #[ORM\Column(length: 10, enumType: ActivityAction::class)]
        private ActivityAction $action,
        /** Short class name, for example "Venue". */
        #[ORM\Column(length: 40)]
        private string $subjectType,
        #[ORM\Column(type: UuidType::NAME)]
        private Uuid $subjectId,
        #[ORM\Column(length: 400, nullable: true)]
        private ?string $subjectLabel,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?Crew $crew,
        #[ORM\Column(type: 'json')]
        private array $changedFields = [],
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getAction(): ActivityAction
    {
        return $this->action;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): Uuid
    {
        return $this->subjectId;
    }

    public function getSubjectLabel(): ?string
    {
        return $this->subjectLabel;
    }

    public function getCrew(): ?Crew
    {
        return $this->crew;
    }

    /** @return list<string> */
    public function getChangedFields(): array
    {
        return $this->changedFields;
    }
}
