<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Patch;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Patch> */
class PatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Patch::class);
    }

    /** @return list<Patch> */
    public function findAtVenue(Venue $venue, User $user, bool $archived = false): array
    {
        $query = $this->withRevisions()
            ->where($archived ? 'p.archivedAt IS NOT NULL' : 'p.archivedAt IS NULL')
            ->andWhere('s.venue = :venue')
            ->setParameter('venue', $venue);

        return $this->fetch($this->policy->restrict($query, 'p', $user));
    }

    /**
     * @param list<Space> $spaces of venues that the user can see
     *
     * @return list<Patch>
     */
    public function findInSpaces(array $spaces, User $user): array
    {
        $query = $this->withRevisions()
            ->where('p.archivedAt IS NULL')
            ->andWhere('s IN (:spaces)')
            ->setParameter('spaces', array_map(static fn (Space $space): string => $space->getId()->toRfc4122(), $spaces));

        return $this->fetch($this->policy->restrict($query, 'p', $user));
    }

    /** @return list<Patch> every one that would be deleted together with this place, whoever keeps it */
    public function findAllUnder(Venue|Space $place): array
    {
        return $this->fetch($this->withRevisions()->where($place instanceof Venue ? 's.venue = :place' : 's = :place')->setParameter('place', $place));
    }

    private function withRevisions(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('r', 's', 'crew')
            ->join('p.revisions', 'r')
            ->join('p.space', 's')
            ->leftJoin('p.crew', 'crew')
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->addOrderBy('r.number', 'DESC');
    }

    /** @return list<Patch> */
    private function fetch(QueryBuilder $query): array
    {
        /** @var list<Patch> $patches */
        $patches = $query->getQuery()->getResult();

        return $patches;
    }
}
