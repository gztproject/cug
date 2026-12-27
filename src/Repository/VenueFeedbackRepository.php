<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Venue;
use App\Entity\VenueFeedback;
use App\Enum\FeedbackStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<VenueFeedback> */
class VenueFeedbackRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, VenueFeedback::class);
    }

    /** @return list<VenueFeedback> oldest first */
    public function findOpen(Venue $venue): array
    {
        return $this->findBy(['venue' => $venue, 'status' => FeedbackStatus::Open], ['createdAt' => 'ASC']);
    }
}
