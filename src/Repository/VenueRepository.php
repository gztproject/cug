<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\User;
use App\Entity\Venue;
use App\Map\Place;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Venue> */
class VenueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Venue::class);
    }

    public const PAGE_SIZE = 50;

    /** @return list<Venue> one more than a page when there are more */
    public function findPage(User $user, bool $archived, int $page): array
    {
        $query = $this->createQueryBuilder('v')
            ->addSelect('crew', 's')
            ->leftJoin('v.crew', 'crew')
            ->leftJoin('v.spaces', 's')
            ->where($archived ? 'v.archivedAt IS NOT NULL' : 'v.archivedAt IS NULL')
            ->orderBy('v.name', 'ASC')
            ->addOrderBy('v.id', 'ASC');
        $this->policy->restrict($query, 'v', $user);

        $ids = (clone $query)
            ->resetDQLPart('join')
            ->select('v.id', 'v.name')
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE + 1)
            ->getQuery()
            ->getSingleColumnResult();

        /** @var list<Venue> $venues */
        $venues = [] === $ids ? [] : $query
            ->andWhere('v.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        return $venues;
    }

    /** @return list<Venue> which everybody sees, because they have an owner */
    public function findOwnedBy(Crew $crew): array
    {
        /** @var list<Venue> $venues */
        $venues = $this->createQueryBuilder('v')
            ->where('v.crew = :crew')
            ->andWhere('v.ownerConfirmedAt IS NOT NULL')
            ->andWhere('v.archivedAt IS NULL')
            ->setParameter('crew', $crew)
            ->orderBy('v.name', 'ASC')
            ->getQuery()
            ->getResult();

        return $venues;
    }

    /** @return list<Place> venues with a location that the user can see, by name */
    public function findPlaces(User $user): array
    {
        $query = $this->createQueryBuilder('v')
            ->where('v.archivedAt IS NULL')
            ->andWhere('v.latitude IS NOT NULL')
            ->orderBy('v.name', 'ASC');

        /** @var list<Venue> $venues */
        $venues = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return array_map(Place::of(...), $venues);
    }

    public function countWithoutLocation(User $user): int
    {
        $query = $this->createQueryBuilder('v')->select('COUNT(v.id)')->where('v.archivedAt IS NULL')->andWhere('v.latitude IS NULL');

        return (int) $this->policy->restrict($query, 'v', $user)->getQuery()->getSingleScalarResult();
    }

    /** @return list<Venue> with their spaces, by name */
    public function findAllVisibleTo(User $user): array
    {
        $query = $this->createQueryBuilder('v')
            ->addSelect('s')
            ->join('v.spaces', 's')
            ->where('v.archivedAt IS NULL')
            ->orderBy('v.name', 'ASC')
            ->addOrderBy('v.id', 'ASC')
            ->addOrderBy('s.createdAt', 'ASC');

        /** @var list<Venue> $venues */
        $venues = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return $venues;
    }
}
