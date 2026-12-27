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
use App\Repository\PatchRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The lighting patch of a space, with its history. What the Unbound 512 app calls a venue is one of these.
 *
 * It stays in the space it was made for, because performances there refer to it.
 */
#[ORM\Entity(repositoryClass: PatchRepository::class)]
class Patch implements Attached, Tracked, Archivable
{
    use ArchivableTrait;
    use ScopedTrait;
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Space $space;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(groups: ['details'])]
    #[Assert\Length(max: 120)]
    private string $name = '';

    /** The id in the app's file. Not unique: the same file may be in several spaces. Null while only files of an unknown version are here. */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $externalId = null;

    /** @var Collection<int, PatchRevision> */
    #[ORM\OneToMany(targetEntity: PatchRevision::class, mappedBy: 'patch', cascade: ['persist'])]
    #[ORM\OrderBy(['number' => 'DESC'])]
    private Collection $revisions;

    public function __construct(Space $space, User $owner, Scope $scope)
    {
        $this->id = Uuid::v7();
        $this->space = $space;
        $this->owner = $owner;
        $this->setScope($scope);
        $this->revisions = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSpace(): Space
    {
        return $this->space;
    }

    /** Only before it is saved. */
    public function setSpace(Space $space): static
    {
        $this->space = $space;

        return $this;
    }

    public function getVenue(): Venue
    {
        return $this->space->getVenue();
    }

    public function getHomes(): array
    {
        return [$this->getVenue()];
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): static
    {
        $this->externalId = $externalId;

        return $this;
    }

    /** @return Collection<int, PatchRevision> newest first */
    public function getRevisions(): Collection
    {
        return $this->revisions;
    }

    public function getLatestRevision(): PatchRevision
    {
        $latest = null;
        foreach ($this->revisions as $revision) {
            if (null === $latest || $revision->getNumber() > $latest->getNumber()) {
                $latest = $revision;
            }
        }

        return $latest ?? throw new \LogicException('A patch always has a revision.');
    }

    public function getActivityLabel(): string
    {
        return $this->name;
    }

    public function getActivityScope(): Scoped
    {
        return $this;
    }
}
