<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Attached;
use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\ArchivableTrait;
use App\Entity\Trait\ScopedTrait;
use App\Entity\Trait\TrackedTrait;
use App\Enum\AttachmentKind;
use App\Repository\AttachmentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A file with its history. It hangs on exactly one record, which a CHECK
 * constraint in the database enforces.
 */
#[ORM\Entity(repositoryClass: AttachmentRepository::class)]
class Attachment implements Attached, Tracked, Archivable
{
    use ArchivableTrait;
    use ScopedTrait;
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Venue $venue = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Space $space = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Show $show = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Performance $performance = null;

    #[ORM\Column(length: 10, enumType: AttachmentKind::class)]
    private AttachmentKind $kind = AttachmentKind::Document;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank(groups: ['details'])]
    #[Assert\Length(max: 200)]
    private string $title = '';

    /** @var Collection<int, AttachmentRevision> */
    #[ORM\OneToMany(targetEntity: AttachmentRevision::class, mappedBy: 'attachment', cascade: ['persist'])]
    #[ORM\OrderBy(['number' => 'DESC'])]
    private Collection $revisions;

    public function __construct(Venue|Space|Show|Performance $target, User $owner, Scope $scope)
    {
        $this->id = Uuid::v7();
        $this->owner = $owner;
        $this->setScope($scope);
        $this->revisions = new ArrayCollection();
        $this->moveTo($target);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVenue(): ?Venue
    {
        return $this->venue;
    }

    public function getSpace(): ?Space
    {
        return $this->space;
    }

    public function getShow(): ?Show
    {
        return $this->show;
    }

    public function getPerformance(): ?Performance
    {
        return $this->performance;
    }

    public function getKind(): AttachmentKind
    {
        return $this->kind;
    }

    public function setKind(AttachmentKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function moveTo(Venue|Space|Show|Performance $target): void
    {
        $this->venue = $target instanceof Venue ? $target : null;
        $this->space = $target instanceof Space ? $target : null;
        $this->show = $target instanceof Show ? $target : null;
        $this->performance = $target instanceof Performance ? $target : null;
    }

    public function getTarget(): Venue|Space|Show|Performance
    {
        return $this->venue ?? $this->space ?? $this->show ?? $this->performance ?? throw new \LogicException('An attachment always belongs to something.');
    }

    /** One that the galleries show. A photo that the server can't decode stays among the files. */
    public function isPhoto(): bool
    {
        return AttachmentKind::Photo === $this->kind && $this->getLatestRevision()->isImage();
    }

    public function getHomes(): array
    {
        $target = $this->getTarget();

        return match (true) {
            $target instanceof Space => [$target->getVenue()],
            $target instanceof Performance => array_filter([$target->getShow(), $target->getVenue()]),
            default => [$target],
        };
    }

    /** @return Collection<int, AttachmentRevision> newest first */
    public function getRevisions(): Collection
    {
        return $this->revisions;
    }

    public function getLatestRevision(): AttachmentRevision
    {
        $latest = null;
        foreach ($this->revisions as $revision) {
            if (null === $latest || $revision->getNumber() > $latest->getNumber()) {
                $latest = $revision;
            }
        }

        return $latest ?? throw new \LogicException('An attachment always has a revision.');
    }

    public function getActivityLabel(): string
    {
        return $this->title;
    }

    public function getActivityScope(): Scoped
    {
        return $this;
    }
}
