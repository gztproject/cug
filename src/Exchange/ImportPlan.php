<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

final readonly class ImportPlan
{
    /** @param list<PlannedVenue> $venues */
    public function __construct(
        public ExchangeFile $file,
        public array $venues,
    ) {
    }

    public function count(string $status): int
    {
        return \count(array_filter($this->venues, static fn (PlannedVenue $venue): bool => $venue->status() === $status));
    }
}
