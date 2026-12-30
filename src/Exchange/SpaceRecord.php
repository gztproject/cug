<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Stage\Bar;

/** A space as the file has it. Lengths are written the way the database gives them back. */
final readonly class SpaceRecord
{
    /**
     * @param list<SeatingRecord> $seating
     * @param list<Bar>           $bars    none also when the file is from before there were bars
     */
    public function __construct(
        public string $id,
        public ?string $name,
        public ?string $stageWidth,
        public ?string $stageDepth,
        public ?string $stageHeight,
        public ?int $capacity,
        public ?string $power,
        public ?string $dmxPoints,
        public ?string $rigging,
        public ?string $remarks,
        public array $seating = [],
        public array $bars = [],
    ) {
    }
}
