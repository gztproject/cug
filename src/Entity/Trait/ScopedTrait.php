<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity\Trait;

use App\Entity\Crew;
use App\Entity\Scope;
use App\Entity\User;
use App\Enum\Visibility;
use Doctrine\ORM\Mapping as ORM;

/**
 * Tables using this carry a CHECK constraint with the same rule as setScope():
 * "crew" needs a crew, and "owner" must not have one.
 */
trait ScopedTrait
{
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private User $owner;

    #[ORM\ManyToOne(targetEntity: Crew::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Crew $crew = null;

    #[ORM\Column(length: 10, enumType: Visibility::class)]
    private Visibility $visibility;

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getCrew(): ?Crew
    {
        return $this->crew;
    }

    public function getVisibility(): Visibility
    {
        return $this->visibility;
    }

    public function isVisibleToEveryone(): bool
    {
        return Visibility::Everyone === $this->visibility;
    }

    public function getScope(): Scope
    {
        return new Scope($this->crew, $this->isVisibleToEveryone());
    }

    public function setScope(Scope $scope): static
    {
        $this->crew = $scope->crew;
        $this->visibility = $scope->visibility();

        return $this;
    }
}
