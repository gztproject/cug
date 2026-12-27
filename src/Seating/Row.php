<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

/** A row, from left to right for somebody who looks at the stage. */
final readonly class Row
{
    /**
     * @param list<list<Seat|null>> $blocks what is between the aisles; null where a seat is missing
     * @param bool                  $apart  whether a cross-aisle comes before it
     */
    public function __construct(
        public string $name,
        public array $blocks,
        public bool $apart = false,
    ) {
    }

    /** @return list<Seat> */
    public function seats(): array
    {
        return array_values(array_filter(array_merge(...$this->blocks)));
    }
}
