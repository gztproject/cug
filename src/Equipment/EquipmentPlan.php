<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Equipment;

use App\Exchange\Change;
use App\Exchange\Comparison;
use App\Exchange\VenueComparer;

/** What a table would change about a venue's equipment. */
final readonly class EquipmentPlan
{
    public function __construct(public EquipmentRows $rows, public Comparison $comparison)
    {
    }

    /** @return array<string, Change> */
    public function added(): array
    {
        return array_filter($this->comparison->changes(), static fn (Change $change): bool => VenueComparer::NEW_EQUIPMENT === $change->label);
    }

    /** @return array<string, Change> */
    public function changed(): array
    {
        return array_filter($this->comparison->changes(), static fn (Change $change): bool => VenueComparer::NEW_EQUIPMENT !== $change->label);
    }

    /** Changes when anything does that somebody saw before they decided. */
    public function fingerprint(): string
    {
        return hash('xxh128', json_encode(array_map(static fn (Change $change): array => [$change->before, $change->after], $this->comparison->changes()), \JSON_THROW_ON_ERROR));
    }
}
