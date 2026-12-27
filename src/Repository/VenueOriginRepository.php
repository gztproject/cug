<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueOrigin;
use App\Enum\Confidence;
use App\Security\ScopePolicy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<VenueOrigin> */
class VenueOriginRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry, private readonly ScopePolicy $policy)
    {
        parent::__construct($registry, VenueOrigin::class);
    }

    /**
     * Only at venues that the user can see. What others keep to themselves counts as not being here.
     *
     * @param list<string> $recordIds
     *
     * @return list<array{source: string, record: string, venue: string}> the oldest first
     */
    public function findVisible(array $recordIds, User $user): array
    {
        $found = [];
        foreach (array_chunk($recordIds, 1000) as $ids) {
            $query = $this->createQueryBuilder('o')
                ->join('o.venue', 'v')
                ->where('o.recordId IN (:ids)')
                ->setParameter('ids', $ids)
                ->orderBy('o.id', 'ASC');
            /** @var list<VenueOrigin> $origins */
            $origins = $this->policy->restrict($query, 'v', $user)->getQuery()->getResult();
            foreach ($origins as $origin) {
                $found[] = [
                    'source' => $origin->getSourceId()->toRfc4122(),
                    'record' => $origin->getRecordId()->toRfc4122(),
                    'venue' => $origin->getVenue()->getId()->toRfc4122(),
                ];
            }
        }

        return $found;
    }

    /**
     * The same rule as Venue::isUncertain(), for a list.
     *
     * @param list<Venue> $venues
     *
     * @return array<string, true> by the venue's id
     */
    public function findUncertain(array $venues): array
    {
        /** @var list<Venue> $uncertain */
        $uncertain = [] === $venues ? [] : $this->getEntityManager()->createQueryBuilder()
            ->select('v')
            ->from(Venue::class, 'v')
            ->join('v.origins', 'o')
            ->where('v IN (:venues)')
            ->andWhere('o.confidence = :low')
            ->andWhere('v.lastCheckedAt IS NULL OR v.lastCheckedAt < o.importedAt')
            ->setParameter('venues', $venues)
            ->setParameter('low', Confidence::Low->value)
            ->getQuery()
            ->getResult();

        return array_fill_keys(array_map(static fn (Venue $venue): string => $venue->getId()->toRfc4122(), $uncertain), true);
    }
}
