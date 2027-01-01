<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Crew;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * What happens only once isn't among the shows. Only the archive has it, because nothing else leads to it there.
 *
 * @extends ServiceEntityRepository<Show>
 */
class ShowRepository extends ServiceEntityRepository
{
    public const PAGE_SIZE = 50;

    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Show::class);
    }

    /** @return list<Show> one more than a page when there are more */
    public function findPage(User $user, bool $archived, int $page): array
    {
        /** @var list<Show> $shows */
        $shows = $this->visibleTo($user, $archived)
            ->setFirstResult(($page - 1) * self::PAGE_SIZE)
            ->setMaxResults(self::PAGE_SIZE + 1)
            ->getQuery()
            ->getResult();

        return $shows;
    }

    /** @return list<Show> by title */
    public function findAllVisibleTo(User $user): array
    {
        /** @var list<Show> $shows */
        $shows = $this->visibleTo($user, false)->getQuery()->getResult();

        return $shows;
    }

    /** @return list<Show> those that the user may put on the calendar of a crew */
    public function findForCalendar(User $user): array
    {
        /** @var list<Show> $shows */
        $shows = $this->visibleTo($user, false)->getQuery()->getResult();

        return array_values(array_filter($shows, fn (Show $show): bool => true === $show->getCrew()?->isCalendarEnabled() && $this->policy->canEdit($show, $user)));
    }

    /** @return list<Show> those the user may add a performance to, at a venue that all who keep the show can see */
    public function findPlayableAt(Venue $venue, User $user): array
    {
        /** @var list<Show> $shows */
        $shows = $this->visibleTo($user, false)->getQuery()->getResult();

        return array_values(array_filter($shows, fn (Show $show): bool => $this->policy->canEdit($show, $user)
            && $this->policy->keeperSees($show, $venue->getScope(), $venue->getOwner())));
    }

    private function visibleTo(User $user, bool $archived): QueryBuilder
    {
        $query = $this->createQueryBuilder('sh')
            ->addSelect('crew')
            ->leftJoin('sh.crew', 'crew')
            ->where($archived ? 'sh.archivedAt IS NOT NULL' : 'sh.archivedAt IS NULL AND sh.oneOff = false')
            ->orderBy('sh.title', 'ASC')
            ->addOrderBy('sh.id', 'ASC');

        return $this->policy->restrict($query, 'sh', $user);
    }

    /** @return list<Show> by title, those that this crew keeps */
    public function findOfCrew(Crew $crew): array
    {
        return $this->findBy(['crew' => $crew, 'archivedAt' => null, 'oneOff' => false], ['title' => 'ASC', 'id' => 'ASC']);
    }
}
