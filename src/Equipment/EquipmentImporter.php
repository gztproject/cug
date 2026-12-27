<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Equipment;

use App\Entity\EquipmentItem;
use App\Entity\Venue;
use App\Exchange\Comparison;
use App\Exchange\InvalidExchangeFile;
use App\Exchange\VenueComparer;
use App\Repository\EquipmentItemRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/** Compares a table with a venue's equipment, and carries out what somebody chose of it. */
final readonly class EquipmentImporter
{
    public function __construct(
        private EquipmentTable $table,
        private VenueComparer $comparer,
        private EquipmentItemRepository $equipment,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** @throws InvalidExchangeFile */
    public function plan(Venue $venue, string $content): EquipmentPlan
    {
        $items = $this->equipment->findBy(['venue' => $venue], ['createdAt' => 'ASC', 'id' => 'ASC']);
        $rows = $this->table->read($content, $venue, $items);
        $comparison = new Comparison();
        foreach ($venue->getActiveSpaces() as $space) {
            $comparison->isSpace($space->getId()->toRfc4122(), $space);
        }
        $active = array_values(array_filter($items, static fn (EquipmentItem $item): bool => !$item->isArchived()));
        // A row that says which item it is must not lose it to one that only has the same name.
        $ids = array_intersect(array_column($rows->records, 'id'), array_map(static fn (EquipmentItem $item): string => $item->getId()->toRfc4122(), $active));
        $this->comparer->compareEquipment($comparison, $rows->records, $venue, $active, array_combine($ids, $ids));

        return new EquipmentPlan($rows, $comparison);
    }

    /**
     * @param list<string> $keys the changes to carry out
     * @param string       $seen the fingerprint of the plan they were chosen from
     *
     * @return bool false when something has changed since then, and then nothing is saved
     *
     * @throws InvalidExchangeFile
     */
    public function import(Venue $venue, string $content, array $keys, string $seen): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($venue, $content, $keys, $seen): bool {
            // The same table sent twice at once doesn't add anything twice.
            $this->entityManager->lock($venue, LockMode::PESSIMISTIC_WRITE);
            $plan = $this->plan($venue, $content);
            if (!hash_equals($plan->fingerprint(), $seen)) {
                return false;
            }
            $plan->comparison->apply($keys);
            foreach ($plan->comparison->newEquipment() as $item) {
                $this->entityManager->persist($item);
            }

            return true;
        });
    }
}
