<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AppRelease;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AppRelease> */
class AppReleaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AppRelease::class);
    }

    /** @return list<AppRelease> the one that was added last comes first; that is the one people get */
    public function findNewestFirst(): array
    {
        return $this->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function findNewest(): ?AppRelease
    {
        return $this->findOneBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
