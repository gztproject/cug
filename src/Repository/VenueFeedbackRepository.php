<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\VenueFeedback;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Venue;
use App\Enum\FeedbackStatus;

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
        return $this->findBy(["venue" => $venue, "status" => FeedbackStatus::Open], ["createdAt" => "ASC"]);
    }
}
