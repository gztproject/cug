<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Assignment;
use App\Entity\Crew;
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

    /**
     * What these crews have on between two days, oldest first. An archived show has no future any more,
     * but keeps its past.
     *
     * @param list<Crew> $crews        of the user
     * @param bool       $onlyAssigned only where the user works
     *
     * @return list<Performance> at the venues that the user can see
     */
    public function findInCalendar(User $user, array $crews, \DateTimeImmutable $today, \DateTimeImmutable $from, ?\DateTimeImmutable $to = null, bool $onlyAssigned = false): array
    {
        $query = $this->withShowAndVenue()
            ->addSelect('COALESCE(p.callTime, p.startTime) AS HIDDEN firstTime')
            ->where('sh.crew IN (:crews)')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('p.startsOn >= :from OR p.endsOn >= :from')
            ->andWhere('sh.archivedAt IS NULL OR (p.startsOn < :today AND (p.endsOn IS NULL OR p.endsOn < :today))')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('firstTime', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews))
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('today', $today, 'date_immutable');
        if (null !== $to) {
            $query->andWhere('p.startsOn <= :to')->setParameter('to', $to, 'date_immutable');
        }
        if ($onlyAssigned) {
            $query->andWhere('EXISTS (SELECT 1 FROM '.Assignment::class.' a WHERE a.performance = p AND a.crew = sh.crew AND a.user = :user)')
                ->setParameter('user', $user->getId()->toRfc4122());
        }

        /** @var list<Performance> $performances */
        $performances = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return $performances;
    }

    /**
     * What the user's own crews and the user have on from today, also with the calendar turned off. What others only share isn't theirs to go to.
     *
     * @return list<Performance> soonest first, at the venues that the user can see
     */
    public function findComing(User $user, \DateTimeImmutable $today, int $limit): array
    {
        $query = $this->withShowAndVenue()
            ->addSelect('COALESCE(p.callTime, p.startTime) AS HIDDEN firstTime')
            ->where('sh.crew IN (:crews) OR (sh.crew IS NULL AND sh.owner = :user)')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('sh.archivedAt IS NULL')
            ->andWhere('p.startsOn >= :today OR p.endsOn >= :today')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('firstTime', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $user->getCrews()))
            ->setParameter('user', $user->getId()->toRfc4122())
            ->setParameter('today', $today, 'date_immutable')
            ->setMaxResults($limit);

        /** @var list<Performance> $performances */
        $performances = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return $performances;
    }

    /**
     * The next one of each of these shows, or the one that is on.
     *
     * @param list<Show> $shows
     *
     * @return array<string, Performance> by the id of the show, at the venues that the user can see
     */
    public function findNextOf(array $shows, User $user, \DateTimeImmutable $today): array
    {
        $query = $this->withShowAndVenue()
            ->where('p.show IN (:shows)')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('p.startsOn >= :today OR p.endsOn >= :today')
            ->orderBy('p.startsOn', 'DESC')
            ->addOrderBy('p.id', 'DESC')
            ->setParameter('shows', array_map(static fn (Show $show): string => $show->getId()->toRfc4122(), $shows))
            ->setParameter('today', $today, 'date_immutable');
        /** @var list<Performance> $performances */
        $performances = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        $next = [];
        foreach ($performances as $performance) {
            $next[$performance->getShow()->getId()->toRfc4122()] = $performance;
        }

        return $next;
    }

    /** @return list<Performance> of the shows that this crew keeps, from this day on */
    public function findOfCrewFrom(Crew $crew, \DateTimeImmutable $from): array
    {
        /** @var list<Performance> $performances */
        $performances = $this->withShowAndVenue()
            ->where('sh.crew = :crew')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('p.startsOn >= :from')
            ->setParameter('crew', $crew)
            ->setParameter('from', $from, 'date_immutable')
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
