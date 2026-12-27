<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Equipment;

use App\Entity\EquipmentItem;
use App\Enum\EquipmentKind;

/** A venue's equipment sorted the way it is shown: by kind, and what nobody has sorted yet at the end. */
final readonly class EquipmentTree
{
    /**
     * @param array<string, array<string, list<EquipmentItem>>> $groups   by group and kind
     * @param list<EquipmentItem>                               $unsorted
     */
    private function __construct(public array $groups, public array $unsorted)
    {
    }

    /** @param list<EquipmentItem> $items */
    public static function of(array $items): self
    {
        $byKind = [];
        foreach ($items as $item) {
            $byKind[$item->getKind()->value ?? ''][] = $item;
        }
        $groups = [];
        foreach (EquipmentKind::cases() as $kind) {
            if (isset($byKind[$kind->value])) {
                $groups[$kind->group()->value][$kind->value] = $byKind[$kind->value];
            }
        }

        return new self($groups, $byKind[''] ?? []);
    }

    /** @return list<EquipmentItem> */
    public function items(): array
    {
        $items = [];
        foreach ($this->groups as $kinds) {
            array_push($items, ...array_merge(...array_values($kinds)));
        }

        return [...$items, ...$this->unsorted];
    }

    public function isEmpty(): bool
    {
        return [] === $this->groups && [] === $this->unsorted;
    }
}
