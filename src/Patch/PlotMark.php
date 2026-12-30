<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/** One spot on a plot, in pixels, with the heads that are there: several on a boom, one above the other. */
final readonly class PlotMark
{
    /** @param non-empty-list<PatchHead> $heads */
    public function __construct(
        public float $x,
        public float $y,
        public array $heads,
        /** Plot::FLOWN, Plot::FLOOR or Plot::UNKNOWN. */
        public string $sheet,
        /** The numbers of the heads, as short as a plot needs them. */
        public string $label,
        /** Universe and address, where there is room to write them and one head to write them for. */
        public ?string $address,
    ) {
    }

    /** Not one of its heads has an address yet. */
    public function isUnpatched(): bool
    {
        return array_all($this->heads, static fn (PatchHead $head): bool => !$head->isPatched());
    }
}
