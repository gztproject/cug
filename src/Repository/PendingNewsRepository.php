<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PendingNews;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\NoticeKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PendingNews> */
final class PendingNewsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PendingNews::class);
    }

    /** @return list<PendingNews> oldest first, so that the first of a person and performance says how it was to begin with */
    public function findAllWaiting(): array
    {
        /** @var list<PendingNews> $news */
        $news = $this->createQueryBuilder('n')
            ->addSelect('u', 'p', 'sh')
            ->join('n.user', 'u')
            ->join('n.performance', 'p')
            ->join('p.show', 'sh')
            ->orderBy('n.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $news;
    }

    /** Whether this person is still to hear that they were taken off this performance. */
    public function isWaitingToHearOfRemoval(User $user, Performance $performance): bool
    {
        return null !== $this->findOneBy(['user' => $user, 'performance' => $performance, 'kind' => NoticeKind::Removed]);
    }
}
