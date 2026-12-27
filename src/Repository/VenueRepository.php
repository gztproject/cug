<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Venue;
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
