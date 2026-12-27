<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

/** A seat with the place of its middle on the drawing. */
final readonly class PlacedSeat
{
    public function __construct(
        public Seat $seat,
        public float $x,
        public float $y,
    ) {
    }
}
