<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

final readonly class PlacedSection
{
    /**
     * @param list<PlacedRow> $rows
     * @param float           $x    middle of its name
     * @param float           $y    foot of its name
     */
    public function __construct(
        public string $name,
        public array $rows,
        public float $x,
        public float $y,
    ) {
    }

    public function count(): int
    {
        return array_sum(array_map(static fn (PlacedRow $row): int => \count($row->seats), $this->rows));
    }

    public function countAccessible(): int
    {
        return $this->countWhere(static fn (Seat $seat): bool => $seat->accessible);
    }

    public function countRestricted(): int
    {
        return $this->countWhere(static fn (Seat $seat): bool => $seat->restricted);
    }

    /** @param \Closure(Seat): bool $is */
    private function countWhere(\Closure $is): int
    {
        return array_sum(array_map(static fn (PlacedRow $row): int => \count(array_filter($row->seats, static fn (PlacedSeat $placed): bool => $is($placed->seat))), $this->rows));
    }
}
