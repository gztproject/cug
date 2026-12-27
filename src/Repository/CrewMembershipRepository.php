<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Enum\CrewRole;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CrewMembership> */
class CrewMembershipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CrewMembership::class);
    }

    /** @return list<CrewMembership> by name */
    public function findIn(Crew $crew): array
    {
        /** @var list<CrewMembership> $memberships */
        $memberships = $this->createQueryBuilder('m')
            ->addSelect('u')
            ->join('m.user', 'u')
            ->where('m.crew = :crew')
            ->setParameter('crew', $crew)
            ->orderBy('u.name', 'ASC')
            ->addOrderBy('u.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $memberships;
    }

    /** Whether a crew would have nobody left to look after it without this membership. */
    public function isLastAdministrator(CrewMembership $membership): bool
    {
        return CrewRole::Administrator === $membership->getRole()
            && !array_any($this->findIn($membership->getCrew()), static fn (CrewMembership $other): bool => $other !== $membership
                && CrewRole::Administrator === $other->getRole()
                && $other->getUser()->isActive());
    }
}
