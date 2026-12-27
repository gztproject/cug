<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

final readonly class Seat
{
    public function __construct(
        public string $number,
        public bool $accessible = false,
        public bool $restricted = false,
    ) {
    }
}
