<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Repository\CrewRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** People who work together: a touring crew, a company, or the house that a venue belongs to. */
#[ORM\Entity(repositoryClass: CrewRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_crew_slug', fields: ['slug'])]
#[UniqueEntity(fields: ['slug'], message: 'crew.slug_taken')]
class Crew implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 80)]
    private string $name = '';

    /** Short name used in OIDC_ROLE_MAP, for example "editor@north". */
    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 60)]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(-[a-z0-9]+)*$/', message: 'crew.slug_format')]
    private string $slug = '';

    /** A module: with it off, nothing on the site mentions a calendar to this crew. */
    #[ORM\Column(options: ['default' => false])]
    private bool $calendarEnabled = false;

    /** @var Collection<int, CrewMembership> */
    #[ORM\OneToMany(targetEntity: CrewMembership::class, mappedBy: 'crew', cascade: ['persist'], orphanRemoval: true)]
    private Collection $memberships;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->memberships = new ArrayCollection();
    }

    public function __toString(): string
    {
        return $this->name;
    }

    public function getId(): Uuid
    {
        return $this->id;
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

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function isCalendarEnabled(): bool
    {
        return $this->calendarEnabled;
    }

    public function setCalendarEnabled(bool $calendarEnabled): static
    {
        $this->calendarEnabled = $calendarEnabled;

        return $this;
    }

    /** @return Collection<int, CrewMembership> */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    public function getActivityLabel(): string
    {
        return $this->name;
    }

    public function getActivityScope(): ?Scoped
    {
        return null;
    }
}
