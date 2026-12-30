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
        /** Null together with the address: a head that isn't patched is on no universe. */
        public ?int $universe,
        /** Its first channel, 1 to 512. Null for a head that is on the plot and has no address yet. */
        public ?int $address,
        public int $channels,
        /** Where it is in the file, counted from 0. */
        public int $position = 0,
        /** Which of the file's types it has. */
        public int $typeIndex = 0,
        /**
         * Where it is on the plot, in millimetres from the middle of the stage's front edge: to the right
         * as the audience sees it, and away from the audience. Both or neither.
         */
        public ?int $x = null,
        public ?int $y = null,
        /** How high above the stage floor, in millimetres; below it in a pit. Null when nobody knows. */
        public ?int $z = null,
        /** What it hangs or stands on. */
        public ?string $bar = null,
    ) {
    }

    public function isPatched(): bool
    {
        return null !== $this->address;
    }

    public function hasPlace(): bool
    {
        return null !== $this->x && null !== $this->y;
    }
}
