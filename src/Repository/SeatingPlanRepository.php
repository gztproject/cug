<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SeatingPlan;
use App\Entity\Venue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SeatingPlan> */
class SeatingPlanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SeatingPlan::class);
    }

    /**
     * @param list<Venue> $venues
     *
     * @return array<string, list<SeatingPlan>> by the venue's id, also archived ones
     */
    public function findOfVenues(array $venues): array
    {
        /** @var list<SeatingPlan> $plans */
        $plans = [] === $venues ? [] : $this->createQueryBuilder('p')
            ->addSelect('s')
            ->join('p.space', 's')
            ->where('s.venue IN (:venues)')
            ->setParameter('venues', $venues)
            ->orderBy('p.createdAt', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
        $found = [];
        foreach ($plans as $plan) {
            $found[$plan->getVenue()->getId()->toRfc4122()][] = $plan;
        }

        return $found;
    }

    /** @return list<SeatingPlan> */
    public function findAtVenue(Venue $venue, bool $archived = false): array
    {
        /** @var list<SeatingPlan> $plans */
        $plans = $this->createQueryBuilder('p')
            ->join('p.space', 's')
            ->where('s.venue = :venue')
            ->andWhere($archived ? 'p.archivedAt IS NOT NULL' : 'p.archivedAt IS NULL')
            ->setParameter('venue', $venue)
            ->orderBy('p.name', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $plans;
    }
}
