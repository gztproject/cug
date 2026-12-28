<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/** One line of the heads table. */
final readonly class PatchHead
{
    public function __construct(
        /** The head number on the console. */
        public ?int $number,
        public string $name,
        public string $type,
        /** The mode the fixture has to be set to, for types from a fixture library. */
        public ?string $mode,
        public int $universe,
        public int $address,
        public int $channels,
        /** Where it is in the file, counted from 0. */
        public int $position = 0,
        /** Which of the file's types it has. */
        public int $typeIndex = 0,
    ) {
    }
}
