<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

final readonly class ExchangeFile
{
    /** @param list<VenueRecord> $venues */
    public function __construct(
        public string $sourceId,
        public string $sourceName,
        public array $venues,
    ) {
    }
}
