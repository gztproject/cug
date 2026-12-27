<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Attachment;
use App\Entity\User;
use App\Entity\Venue;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
        $query = $this->createQueryBuilder('a')
            ->addSelect('r', 's', 'crew')
            ->join('a.revisions', 'r')
            ->leftJoin('a.space', 's')
            ->leftJoin('a.crew', 'crew')
            ->where('a.venue = :venue OR s.venue = :venue')
            ->andWhere($archived ? 'a.archivedAt IS NOT NULL' : 'a.archivedAt IS NULL')
            ->setParameter('venue', $venue)
            ->orderBy('a.title', 'ASC')
            ->addOrderBy('r.number', 'DESC');

        /** @var list<Attachment> $attachments */
        $attachments = $this->policy->restrict($query, 'a', $user)->getQuery()->getResult();

        return $attachments;
    }

    /** @return list<Attachment> every one, whoever keeps it */
    public function findAllAtVenue(Venue $venue): array
    {
        /** @var list<Attachment> $attachments */
        $attachments = $this->createQueryBuilder('a')
            ->leftJoin('a.space', 's')
            ->where('a.venue = :venue OR s.venue = :venue')
            ->setParameter('venue', $venue)
            ->getQuery()
            ->getResult();

        return $attachments;
    }
}
