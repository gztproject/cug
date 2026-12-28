<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/** A type of head in a venue file. */
final readonly class HeadType
{
    public function __construct(
        public string $name,
        /** The mode the fixture has to be set to, for types from a fixture library. */
        public ?string $mode,
        public int $channels,
    ) {
    }

    public function label(): string
    {
        return null === $this->mode ? $this->name : $this->name.', '.$this->mode;
    }
}
