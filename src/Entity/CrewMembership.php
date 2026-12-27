<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Contract\Scoped;
use App\Entity\Contract\Tracked;
use App\Entity\Trait\TrackedTrait;
use App\Enum\CrewRole;
use App\Enum\MembershipSource;
use App\Repository\CrewMembershipRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: CrewMembershipRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_membership_user_crew', fields: ['user', 'crew'])]
#[UniqueEntity(fields: ['user', 'crew'], message: 'membership.exists')]
class CrewMembership implements Tracked
{
    use TrackedTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'memberships')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(inversedBy: 'memberships')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Crew $crew;

    #[ORM\Column(length: 10, enumType: CrewRole::class)]
    private CrewRole $role = CrewRole::Viewer;

    #[ORM\Column(length: 10, enumType: MembershipSource::class)]
    private MembershipSource $source = MembershipSource::Manual;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public static function of(User $user, Crew $crew, CrewRole $role, MembershipSource $source = MembershipSource::Manual): self
    {
        $membership = new self();
        $membership->user = $user;
        $membership->crew = $crew;
        $membership->role = $role;
        $membership->source = $source;
        $user->getMemberships()->add($membership);
        $crew->getMemberships()->add($membership);

        return $membership;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getCrew(): Crew
    {
        return $this->crew;
    }

    public function setCrew(Crew $crew): static
    {
        $this->crew = $crew;

        return $this;
    }

    public function getRole(): CrewRole
    {
        return $this->role;
    }

    public function setRole(CrewRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getSource(): MembershipSource
    {
        return $this->source;
    }

    public function setSource(MembershipSource $source): static
    {
        $this->source = $source;

        return $this;
    }

    public function getActivityLabel(): string
    {
        return \sprintf('%s, %s: %s', $this->user->getName(), $this->crew->getName(), $this->role->value);
    }

    public function getActivityScope(): ?Scoped
    {
        return null;
    }
}
