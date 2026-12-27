<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EquipmentItem;
use App\Entity\Venue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<EquipmentItem> */
class EquipmentItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EquipmentItem::class);
    }

    /** @return list<EquipmentItem> */
    public function findAtVenue(Venue $venue, bool $archived = false): array
    {
        /** @var list<EquipmentItem> $items */
        $items = $this->createQueryBuilder('e')
            ->addSelect('s')
            ->leftJoin('e.space', 's')
            ->where('e.venue = :venue')
            ->andWhere($archived ? 'e.archivedAt IS NOT NULL' : 'e.archivedAt IS NULL')
            ->setParameter('venue', $venue)
            ->orderBy('e.category', 'ASC')
            ->addOrderBy('e.manufacturer', 'ASC')
            ->addOrderBy('e.model', 'ASC')
            ->getQuery()
            ->getResult();

        return $items;
    }

    /** @return list<string> */
    public function findCategories(): array
    {
        /** @var list<string> $categories */
        $categories = $this->createQueryBuilder('e')
            ->select('DISTINCT e.category')
            ->join('e.venue', 'v')
            ->where('v.visibility = :everyone')
            ->andWhere('e.category IS NOT NULL')
            ->setParameter('everyone', \App\Enum\Visibility::Everyone->value)
            ->orderBy('e.category', 'ASC')
            ->setMaxResults(200)
            ->getQuery()
            ->getSingleColumnResult();

        return $categories;
    }

    /**
     * @param list<Venue> $venues
     *
     * @return array<string, list<EquipmentItem>> by the venue's id, also archived ones
     */
    public function findOfVenues(array $venues): array
    {
        $found = [];
        foreach ([] === $venues ? [] : $this->findBy(['venue' => $venues], ['createdAt' => 'ASC', 'id' => 'ASC']) as $item) {
            $found[$item->getVenue()->getId()->toRfc4122()][] = $item;
        }

        return $found;
    }
}
