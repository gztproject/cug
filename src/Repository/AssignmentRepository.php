<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Assignment;
use App\Entity\Performance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Assignment> */
class AssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Assignment::class);
    }

    /**
     * Only those of the crew that keeps the show now. Whether somebody may see them is for the caller to ask.
     *
     * @param list<Performance> $performances
     *
     * @return array<string, list<Assignment>> by the performance's id, people in the order of their names
     */
    public function findAt(array $performances): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->createQueryBuilder('a')
            ->addSelect('u')
            ->join('a.user', 'u')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->where('a.performance IN (:performances)')
            ->andWhere('a.crew = sh.crew')
            ->orderBy('u.name', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->setParameter('performances', array_map(static fn (Performance $performance): string => $performance->getId()->toRfc4122(), $performances))
            ->getQuery()
            ->getResult();

        $found = [];
        foreach ($assignments as $assignment) {
            $found[$assignment->getPerformance()->getId()->toRfc4122()][] = $assignment;
        }

        return $found;
    }

    /** @return list<Assignment> that the person hasn't been told about, see App\Push\WorkNews */
    public function findUnannounced(): array
    {
        /** @var list<Assignment> $assignments */
        $assignments = $this->createQueryBuilder('a')
            ->addSelect('u', 'p', 'sh')
            ->join('a.user', 'u')
            ->join('a.performance', 'p')
            ->join('p.show', 'sh')
            ->where('a.announcedAt IS NULL')
            ->orderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $assignments;
    }
}
