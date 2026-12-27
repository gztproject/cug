<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueFeedback;
use App\Enum\FeedbackStatus;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<VenueFeedback> */
class VenueFeedbackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, VenueFeedback::class);
    }

    /** @return list<VenueFeedback> oldest first */
    public function findOpen(Venue $venue): array
    {
        return $this->findBy(['venue' => $venue, 'status' => FeedbackStatus::Open], ['createdAt' => 'ASC']);
    }

    /** @return list<VenueFeedback> oldest first, those that the user may settle */
    public function findOpenFor(User $user): array
    {
        $query = $this->createQueryBuilder('f')
            ->addSelect('v')
            ->join('f.venue', 'v')
            ->where('f.status = :open')
            ->andWhere('v.archivedAt IS NULL')
            ->orderBy('f.createdAt', 'ASC')
            ->addOrderBy('f.id', 'ASC')
            ->setParameter('open', FeedbackStatus::Open->value);
        /** @var list<VenueFeedback> $feedback */
        $feedback = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();

        return array_values(array_filter($feedback, fn (VenueFeedback $one): bool => $this->policy->canEdit($one->getVenue(), $user)));
    }
}
