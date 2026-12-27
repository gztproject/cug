<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

final readonly class PlacedRow
{
    /**
     * @param non-empty-list<PlacedSeat>      $seats
     * @param list<array{x: float, y: float}> $ends  where its name goes, before the first seat and behind the last one
     */
    public function __construct(
        public string $name,
        public array $seats,
        public array $ends,
    ) {
    }
}
