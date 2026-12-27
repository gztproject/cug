<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Map;

final readonly class FoundLocation
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        /** What the geocoder calls it, so that a person can tell whether it is the right one. */
        public string $label,
        /** Down to the street. Otherwise only the town is right. */
        public bool $exact,
    ) {
    }
}
