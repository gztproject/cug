<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\ExternalCalendar;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ExternalCalendar> */
class ExternalCalendarRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExternalCalendar::class);
    }

    /**
     * @param list<Crew> $crews
     *
     * @return list<ExternalCalendar> by the names of the crew and the calendar
     */
    public function findOfCrews(array $crews): array
    {
        /** @var list<ExternalCalendar> $calendars */
        $calendars = $this->createQueryBuilder('c')
            ->addSelect('crew', 'sh')
            ->join('c.crew', 'crew')
            ->leftJoin('c.show', 'sh')
            ->where('c.crew IN (:crews)')
            ->orderBy('crew.name', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setParameter('crews', array_map(static fn (Crew $crew): string => $crew->getId()->toRfc4122(), $crews))
            ->getQuery()
            ->getResult();

        return $calendars;
    }

    /**
     * Those that couldn't be read the last time, of every crew. For whoever looks after the site.
     *
     * @return list<ExternalCalendar>
     */
    public function findFailing(): array
    {
        /** @var list<ExternalCalendar> $calendars */
        $calendars = $this->createQueryBuilder('c')->addSelect('crew')->join('c.crew', 'crew')
            ->where('c.problem IS NOT NULL')
            ->orderBy('crew.name')->addOrderBy('c.name')
            ->getQuery()->getResult();

        return $calendars;
    }

    /** @return list<ExternalCalendar> those that it is time to read again, longest waiting first */
    public function findDue(\DateTimeImmutable $now, int $limit): array
    {
        /** @var list<ExternalCalendar> $calendars */
        $calendars = $this->createQueryBuilder('c')
            ->join('c.crew', 'crew')
            ->where('c.nextReadAt <= :now')
            ->andWhere('crew.calendarEnabled = true')
            ->orderBy('c.nextReadAt', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->setParameter('now', $now)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $calendars;
    }
}
