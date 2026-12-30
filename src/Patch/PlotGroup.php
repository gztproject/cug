<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

use App\Stage\Bar;

/** The heads of one bar, as they hang along it. Those without a bar are a group of their own. */
final readonly class PlotGroup
{
    /** @param non-empty-list<PatchHead> $heads from the left of the stage to the right, as the audience sees it */
    public function __construct(
        /** As the space calls the bar, otherwise as the patch does. Null for heads without a bar. */
        public ?string $name,
        /** Null where the space has no bar of this name. */
        public ?Bar $bar,
        public array $heads,
        public string $sheet,
    ) {
    }
}
