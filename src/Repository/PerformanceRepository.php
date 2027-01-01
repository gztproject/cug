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
use App\Enum\Answer;
use App\Enum\PerformanceStatus;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Mapping\ClassMetadata;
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

        return $this->list($this->policy->restrict($query, 'sh', $user));
    }

    /**
     * The last time before this day that something went wrong here and somebody wrote it down. It is what whoever goes
     * there next should read first.
     *
     * @return Performance|null of a show that the user can see
     */
    public function findLastTroubleAt(Venue $venue, User $user, \DateTimeImmutable $before): ?Performance
    {
        $query = $this->withShowAndVenue()
            ->where('v = :venue')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere("p.problems IS NOT NULL AND p.problems <> ''")
            ->andWhere('p.startsOn < :before')
            ->setParameter('venue', $venue)
            ->setParameter('before', $before, 'date_immutable')
            ->setMaxResults(1);

        return $this->list($this->policy->restrict($query, 'sh', $user))[0] ?? null;
    }

    /** @return list<Performance> newest first, at the venues that the user can see or at none */
    public function findOfShow(Show $show, User $user, ?bool $archived = false): array
    {
        $query = $this->withShowAndVenue()
            ->where('sh = :show')
            ->setParameter('show', $show);
        if (null !== $archived) {
            $query->andWhere($archived ? 'p.archivedAt IS NOT NULL' : 'p.archivedAt IS NULL');
        }

        return $this->list($this->policy->restrict($query, 'v', $user, orNone: true));
    }

    /** @return list<Performance> newest first, those that used any revision of this patch, of the shows that the user can see */
    public function findUsing(Patch $patch, User $user): array
    {
        $query = $this->withShowAndVenue()
            ->join('p.patchRevision', 'pr')
            ->where('pr.patch = :patch')
            ->andWhere('p.archivedAt IS NULL')
            ->setParameter('patch', $patch);

        return $this->list($this->policy->restrict($query, 'sh', $user));
    }

    /**
     * Of every show and at every venue that the user can see, not only those of their crews. And those that aren't at
     * a venue, unless it is asked about one.
     *
     * @return list<Performance> soonest first
     */
    public function findBetween(User $user, \DateTimeImmutable $from, \DateTimeImmutable $to, ?Venue $venue, int $limit): array
    {
        $query = $this->withShowAndVenue()
            ->where('p.archivedAt IS NULL')
            ->andWhere('p.startsOn >= :from OR p.endsOn >= :from')
            ->andWhere('p.startsOn <= :to')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('to', $to, 'date_immutable')
            ->setMaxResults($limit);
        if (null !== $venue) {
            $query->andWhere('v = :venue')->setParameter('venue', $venue);
        }

        return $this->list($this->policy->restrict($this->policy->restrict($query, 'sh', $user), 'v', $user, orNone: true));
    }

    /** @return list<Performance> every one, whoever keeps the show */
    public function findAllAt(Venue|Space $place): array
    {
        return $this->list($this->withShowAndVenue()
            ->where($place instanceof Venue ? 'v = :place' : 's = :place')
            ->setParameter('place', $place));
    }

    /**
     * What these crews have on between two days, oldest first. An archived show has no future any more,
     * but keeps its past.
     *
     * @param list<Crew> $crews        of the user
     * @param bool       $onlyAssigned only where the user works
     *
     * @return list<Performance> at the venues that the user can see or at none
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
            // Somebody who said no isn't working there.
            $query->andWhere('EXISTS (SELECT 1 FROM '.Assignment::class.' a WHERE a.performance = p AND a.crew = sh.crew AND a.user = :user AND a.answer <> :no)')
                ->setParameter('user', $user->getId()->toRfc4122())
                ->setParameter('no', Answer::Declined->value);
        }

        return $this->list($this->policy->restrict($query, 'v', $user, orNone: true));
    }

    /**
     * Where this person was put and hasn't said yet whether they can come.
     *
     * @return list<Performance> soonest first, from today on, at the venues that the user can see or at none
     */
    public function findWaitingForAnswerOf(User $user, \DateTimeImmutable $today, int $limit): array
    {
        $crews = $user->getCalendarCrews();
        if ([] === $crews) {
            return [];
        }
        $query = $this->withShowAndVenue()
            ->addSelect('COALESCE(p.callTime, p.startTime) AS HIDDEN firstTime')
            ->where('sh.crew IN (:crews)')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('sh.archivedAt IS NULL')
            ->andWhere('p.status <> :off')
            ->andWhere('p.startsOn >= :today OR p.endsOn >= :today')
            ->andWhere('EXISTS (SELECT 1 FROM '.Assignment::class.' a WHERE a.performance = p AND a.crew = sh.crew AND a.user = :user AND a.answer = :asked)')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('firstTime', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews))
            ->setParameter('user', $user->getId()->toRfc4122())
            ->setParameter('asked', Answer::Asked->value)
            ->setParameter('off', PerformanceStatus::Cancelled->value)
            ->setParameter('today', $today, 'date_immutable')
            ->setMaxResults($limit);

        return $this->list($this->policy->restrict($query, 'v', $user, orNone: true));
    }

    /**
     * What the user's own crews and the user have on from today, also with the calendar turned off. What others only share isn't theirs to go to.
     *
     * @return list<Performance> soonest first, at the venues that the user can see or at none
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

        return $this->list($this->policy->restrict($query, 'v', $user, orNone: true));
    }

    /**
     * Where this person works next, or works now. A date that is off isn't one to go to.
     *
     * @return ?Performance at a venue that the user can see or at none
     */
    public function findNextCallOf(User $user, \DateTimeImmutable $today): ?Performance
    {
        $crews = $user->getCalendarCrews();
        if ([] === $crews) {
            return null;
        }
        $query = $this->withShowAndVenue()
            ->addSelect('COALESCE(p.callTime, p.startTime) AS HIDDEN firstTime')
            ->where('sh.crew IN (:crews)')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('sh.archivedAt IS NULL')
            ->andWhere('p.status <> :off')
            ->andWhere('p.startsOn >= :today OR p.endsOn >= :today')
            ->andWhere('EXISTS (SELECT 1 FROM '.Assignment::class.' a WHERE a.performance = p AND a.crew = sh.crew AND a.user = :user AND a.answer <> :no)')
            ->orderBy('p.startsOn', 'ASC')
            ->addOrderBy('firstTime', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews))
            ->setParameter('user', $user->getId()->toRfc4122())
            ->setParameter('off', PerformanceStatus::Cancelled->value)
            ->setParameter('no', Answer::Declined->value)
            ->setParameter('today', $today, 'date_immutable')
            ->setMaxResults(1);

        return $this->list($this->policy->restrict($query, 'v', $user, orNone: true))[0] ?? null;
    }

    /**
     * The next one of each of these shows, or the one that is on.
     *
     * @param list<Show> $shows
     *
     * @return array<string, Performance> by the id of the show, at the venues that the user can see or at none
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
        $performances = $this->list($this->policy->restrict($query, 'v', $user, orNone: true));

        $next = [];
        foreach ($performances as $performance) {
            $next[$performance->getShow()->getId()->toRfc4122()] = $performance;
        }

        return $next;
    }

    /** @return list<Performance> of the shows that this crew keeps, from this day on */
    public function findOfCrewFrom(Crew $crew, \DateTimeImmutable $from): array
    {
        return $this->list($this->withShowAndVenue()
            ->where('sh.crew = :crew')
            ->andWhere('p.archivedAt IS NULL')
            ->andWhere('p.startsOn >= :from')
            ->setParameter('crew', $crew)
            ->setParameter('from', $from, 'date_immutable'));
    }

    /**
     * A list names the space wherever a venue has several. So the spaces of all the venues in it are read at once,
     * and not venue by venue when the page gets to them.
     *
     * @return list<Performance>
     */
    private function list(QueryBuilder $query): array
    {
        /** @var list<Performance> $performances */
        $performances = $query->getQuery()->setFetchMode(Venue::class, 'spaces', ClassMetadata::FETCH_EAGER)->getResult();

        return $performances;
    }

    private function withShowAndVenue(): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->addSelect('sh', 's', 'v')
            ->join('p.show', 'sh')
            // Not every performance is at a venue.
            ->leftJoin('p.space', 's')
            ->leftJoin('s.venue', 'v')
            ->orderBy('p.startsOn', 'DESC')
            ->addOrderBy('p.id', 'DESC');
    }
}
