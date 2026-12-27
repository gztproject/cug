<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\Venue;

final readonly class ImportResult
{
    /**
     * @param array<string, list<Venue>> $venues   what was done, by Action
     * @param list<int>                  $rejected the records whose decision no longer fits. With any of these, nothing was saved
     */
    public function __construct(
        public ImportPlan $plan,
        public array $venues = [],
        public array $rejected = [],
    ) {
    }

    public function count(Action $action): int
    {
        return \count($this->venues[$action->value] ?? []);
    }
}
