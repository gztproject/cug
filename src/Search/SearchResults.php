<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Search;

final readonly class SearchResults
{
    /**
     * @param list<array<string, mixed>> $venues
     * @param list<array<string, mixed>> $contacts
     * @param list<array<string, mixed>> $shows
     * @param list<array<string, mixed>> $equipment
     * @param list<array<string, mixed>> $patches
     */
    public function __construct(
        public array $venues = [],
        public array $contacts = [],
        public array $shows = [],
        public array $equipment = [],
        public array $patches = [],
    ) {
    }

    public function count(): int
    {
        return \count($this->venues) + \count($this->contacts) + \count($this->shows) + \count($this->equipment) + \count($this->patches);
    }
}
