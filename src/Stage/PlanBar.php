<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Stage;

/** A bar on a plan, in pixels. */
final readonly class PlanBar
{
    public function __construct(
        public Bar $bar,
        public float $x1,
        public float $y1,
        public float $x2,
        public float $y2,
        /** Nobody said how long it is, so it is drawn across the stage. */
        public bool $isMeasured,
        /** Its name, unless it would be written over the name of the bar next to it. */
        public bool $isNamed,
        /** The name is written to the left of it, as for a boom at the left side of the stage. */
        public bool $isNamedLeft = false,
        /** Where the name begins, or ends when it is written to the left. For a turned bar, where its middle is. */
        public float $nameX = 0.0,
        public float $nameY = 0.0,
        /**
         * For a turned bar: by how many degrees its name is turned about the middle of the bar, clockwise
         * as a drawing counts, so that it runs along the bar.
         */
        public ?int $nameTurn = null,
    ) {
    }

    public function isSpot(): bool
    {
        return $this->x1 === $this->x2 && $this->y1 === $this->y2;
    }

    public function middleX(): float
    {
        return round(($this->x1 + $this->x2) / 2, 1);
    }

    public function middleY(): float
    {
        return round(($this->y1 + $this->y2) / 2, 1);
    }
}
