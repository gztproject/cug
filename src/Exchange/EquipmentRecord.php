<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;

final readonly class EquipmentRecord
{
    public function __construct(
        public string $id,
        public ?string $spaceId,
        public ?EquipmentKind $kind,
        public ?string $category,
        public ?string $manufacturer,
        public string $model,
        /** Null when nobody said. */
        public ?int $quantity,
        public ?string $location,
        public EquipmentCondition $condition,
        public ?string $remarks,
    ) {
    }
}
