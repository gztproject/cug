<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\ExternalCalendar;
use App\Entity\IncomingEvent;
use App\Enum\EventState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<IncomingEvent> */
class IncomingEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, IncomingEvent::class);
    }

    /**
     * @param list<Crew> $crews
     *
     * @return list<IncomingEvent> what somebody has to decide about, soonest first
     */
    public function findWaiting(array $crews, \DateTimeImmutable $today): array
    {
        return $this->list($this->of($crews)
            ->andWhere('e.state IN (:states)')
            ->andWhere('e.startsOn >= :today OR e.endsOn >= :today')
            ->setParameter('states', EventState::WAITING)
            ->setParameter('today', $today, 'date_immutable'));
    }

    /** @param list<Crew> $crews */
    public function countWaiting(array $crews, \DateTimeImmutable $today): int
    {
        if ([] === $crews) {
            return 0;
        }

        // Asked on the first page and in the calendar, which only want the number.
        return (int) $this->of($crews)
            ->select('COUNT(e.id)')
            ->resetDQLPart('orderBy')
            ->andWhere('e.state IN (:states)')
            ->andWhere('e.startsOn >= :today OR e.endsOn >= :today')
            ->setParameter('states', EventState::WAITING)
            ->setParameter('today', $today, 'date_immutable')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @param list<Crew> $crews
     *
     * @return list<IncomingEvent> soonest first
     */
    public function findRejected(array $crews, \DateTimeImmutable $today): array
    {
        return $this->list($this->of($crews)
            ->andWhere('e.state = :state')
            ->andWhere('e.startsOn >= :today OR e.endsOn >= :today')
            ->setParameter('state', EventState::Rejected)
            ->setParameter('today', $today, 'date_immutable'));
    }

    /** @return list<IncomingEvent> confirmed ones that still have their performance, the latest decision first. What was once chosen is chosen again. */
    public function findConfirmed(Crew $crew): array
    {
        return $this->list($this->of([$crew])
            ->addSelect('p', 's')
            ->join('e.performance', 'p')
            ->leftJoin('p.space', 's')
            ->andWhere('e.decidedAt IS NOT NULL')
            ->orderBy('e.decidedAt', 'DESC')
            ->setMaxResults(500));
    }

    /** @return array<string, IncomingEvent> everything known of this calendar, by the key in the source, as it is in the database at this moment */
    public function findOfCalendar(ExternalCalendar $calendar): array
    {
        /** @var list<IncomingEvent> $events */
        $events = $this->createQueryBuilder('e')
            ->where('e.calendar = :calendar')
            ->setParameter('calendar', $calendar)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
        $found = [];
        foreach ($events as $event) {
            $found[$event->getSourceKey()] = $event;
        }

        return $found;
    }

    /** @return list<IncomingEvent> that wait and nobody has been told about, soonest first */
    public function findUnannounced(\DateTimeImmutable $today): array
    {
        return $this->list($this->createQueryBuilder('e')
            ->addSelect('c', 'crew')
            ->join('e.calendar', 'c')
            ->join('c.crew', 'crew')
            ->where('e.state IN (:states)')
            ->andWhere('e.announcedAt IS NULL')
            ->andWhere('crew.calendarEnabled = true')
            ->andWhere('e.startsOn >= :today OR e.endsOn >= :today')
            ->orderBy('e.startsOn', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->setParameter('states', EventState::WAITING)
            ->setParameter('today', $today, 'date_immutable'));
    }

    /** @param list<Crew> $crews */
    private function of(array $crews): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->addSelect('c')
            ->join('e.calendar', 'c')
            ->where('c.crew IN (:crews)')
            ->orderBy('e.startsOn', 'ASC')
            ->addOrderBy('e.startTime', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews));
    }

    /** @return list<IncomingEvent> */
    private function list(QueryBuilder $query): array
    {
        /** @var list<IncomingEvent> $events */
        $events = $query->getQuery()->getResult();

        return $events;
    }
}
