<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Attachment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Attachment> */
class AttachmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, Attachment::class);
    }

    /** @return list<Attachment> on the venue itself and on its spaces */
    public function findAtVenue(Venue $venue, User $user, bool $archived = false): array
    {
        return $this->fetch($this->withRevisions($archived)->andWhere('a.venue = :venue OR s.venue = :venue')->setParameter('venue', $venue), $user);
    }

    /**
     * @param list<Performance> $performances those of the show that the user can see
     *
     * @return list<Attachment> on the show itself and on these performances
     */
    public function findOfShow(Show $show, array $performances, User $user, bool $archived = false): array
    {
        $query = $this->withRevisions($archived)
            ->andWhere('a.show = :show OR a.performance IN (:performances)')
            ->setParameter('show', $show)
            ->setParameter('performances', array_map(static fn (Performance $performance): string => $performance->getId()->toRfc4122(), $performances));

        return $this->fetch($query, $user);
    }

    /** @return list<Attachment> */
    public function findOfPerformance(Performance $performance, User $user, bool $archived = false): array
    {
        return $this->fetch($this->withRevisions($archived)->andWhere('a.performance = :performance')->setParameter('performance', $performance), $user);
    }

    /** @return list<Attachment> every one that would be deleted together with this record, whoever keeps it */
    public function findAllUnder(Venue|Space|Show|Performance $record): array
    {
        /** @var list<Attachment> $attachments */
        $attachments = $this->createQueryBuilder('a')
            ->leftJoin('a.space', 's')
            ->leftJoin('a.performance', 'p')
            ->leftJoin('p.space', 'ps')
            ->where(match (true) {
                $record instanceof Venue => 'a.venue = :record OR s.venue = :record OR ps.venue = :record',
                $record instanceof Space => 'a.space = :record OR p.space = :record',
                $record instanceof Show => 'a.show = :record OR p.show = :record',
                default => 'a.performance = :record',
            })
            ->setParameter('record', $record)
            ->getQuery()
            ->getResult();

        return $attachments;
    }

    private function withRevisions(bool $archived): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->addSelect('r', 's', 'crew')
            ->join('a.revisions', 'r')
            ->leftJoin('a.space', 's')
            ->leftJoin('a.crew', 'crew')
            ->where($archived ? 'a.archivedAt IS NOT NULL' : 'a.archivedAt IS NULL')
            ->orderBy('a.createdAt', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->addOrderBy('r.number', 'DESC');
    }

    /** @return list<Attachment> */
    private function fetch(QueryBuilder $query, User $user): array
    {
        /** @var list<Attachment> $attachments */
        $attachments = $this->policy->restrict($query, 'a', $user)->getQuery()->getResult();
        // "Oder 10" comes after "Oder 9". Photos that were added together are numbered like this.
        $order = new \Collator('sl');
        $order->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
        usort($attachments, static fn (Attachment $a, Attachment $b): int => (int) $order->compare($a->getTitle(), $b->getTitle()));

        return $attachments;
    }
}
