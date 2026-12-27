<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueClaim;
use App\Enum\ClaimStatus;
use App\Enum\CrewRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<VenueClaim> */
class VenueClaimRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VenueClaim::class);
    }

    /** @return list<VenueClaim> the oldest first */
    public function findOpen(?Venue $venue = null): array
    {
        return $this->findBy(['status' => ClaimStatus::Open, ...(null === $venue ? [] : ['venue' => $venue])], ['createdAt' => 'ASC']);
    }

    public function countOpen(): int
    {
        return $this->count(['status' => ClaimStatus::Open]);
    }

    /** @return list<VenueClaim> open ones that this user may withdraw */
    public function findOpenOf(Venue $venue, User $user): array
    {
        return array_values(array_filter($this->findOpen($venue), static fn (VenueClaim $claim): bool => $user->isAdministratorOf($claim->getCrew())));
    }

    /** @return list<Crew> for which this user may still claim the venue */
    public function findCrewsToClaimFor(Venue $venue, User $user): array
    {
        $waiting = array_map(static fn (VenueClaim $claim): string => $claim->getCrew()->getId()->toRfc4122(), $this->findOpen($venue));

        return array_values(array_filter($user->getCrews(CrewRole::Administrator), static fn (Crew $crew): bool => !\in_array($crew->getId()->toRfc4122(), $waiting, true)));
    }
}
