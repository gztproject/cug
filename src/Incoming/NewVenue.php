<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

/** A venue that isn't among the known ones, as far as the calendar describes it. */
final readonly class NewVenue
{
    public function __construct(
        public string $name,
        public ?string $address,
        public ?string $postalCode,
        public ?string $city,
        public ?string $country,
    ) {
    }
}
