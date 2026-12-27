<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Performance> */
class PerformanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Performance::class);
    }

    /** @return list<Performance> newest first, of the shows that the user can see; archived shows are part of a venue's history */
    public function findAtVenue(Venue $venue, User $user): array
    {
        $query = $this->withShowAndVenue()
            ->where('v = :venue')
            ->andWhere('p.archivedAt IS NULL')
            ->setParameter('venue', $venue);

        /** @var list<Performance> $performances */
        $performances = $this->policy->restrict($query, 'sh', $user)->getQuery()->getResult();

        return $performances;
    }

    /** @return list<Performance> newest first, at the venues that the user can see */
    public function findOfShow(Show $show, User $user, ?bool $archived = false): array
    {
        $query = $this->withShowAndVenue()
            ->where('sh = :show')
            ->setParameter('show', $show);
        if (null !== $archived) {
            $query->andWhere($archived ? 'p.archivedAt IS NOT NULL' : 'p.archivedAt IS NULL');
        }

        /** @var list<Performance> $performances */
        $performances = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return $performances;
    }

    /** @return list<Performance> newest first, those that used any revision of this patch, of the shows that the user can see */
    public function findUsing(Patch $patch, User $user): array
    {
        $query = $this->withShowAndVenue()
            ->join('p.patchRevision', 'pr')
            ->where('pr.patch = :patch')
            ->andWhere('p.archivedAt IS NULL')
            ->setParameter('patch', $patch);
        /** @var list<Performance> $performances */
        $performances = $this->policy->restrict($query, 'sh', $user)->getQuery()->getResult();

        return $performances;
    }

    /** @return list<Performance> every one, whoever keeps the show */
    public function findAllAt(Venue|Space $place): array
    {
        /** @var list<Performance> $performances */
        $performances = $this->withShowAndVenue()
            ->where($place instanceof Venue ? 'v = :place' : 's = :place')
            ->setParameter('place', $place)
            ->getQuery()
            ->getResult();

        return $performances;
    }

    private function withShowAndVenue(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('sh', 's', 'v')
            ->join('p.show', 'sh')
            ->join('p.space', 's')
            ->join('s.venue', 'v')
            ->orderBy('p.startsOn', 'DESC')
            ->addOrderBy('p.id', 'DESC');
    }
}
