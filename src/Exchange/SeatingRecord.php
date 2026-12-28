<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Seating\Section;

/** A seating plan as the file has it. The rows are the text that somebody typed, see docs/seating.md. */
final readonly class SeatingRecord
{
    /** @param list<Section> $sections */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $remarks,
        public array $sections,
    ) {
    }
}
