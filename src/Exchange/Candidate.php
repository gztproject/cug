<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\Venue;

/** A venue here that a record from a file may be about. */
final readonly class Candidate
{
    /**
     * @param bool        $known      it came from this record before, so this isn't a guess
     * @param ?Comparison $comparison null when the user may not change the venue
     */
    public function __construct(
        public Venue $venue,
        public bool $known,
        public ?Comparison $comparison,
    ) {
    }

    public function id(): string
    {
        return $this->venue->getId()->toRfc4122();
    }

    /** @return array<string, Change> */
    public function changes(): array
    {
        return $this->comparison?->changes() ?? [];
    }
}
