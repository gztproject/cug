<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/** What App\Patch\VenueFileReader found in a file. For display only: the file itself is what is kept and passed on. */
final readonly class VenueFile
{
    public function __construct(
        public int $version,
        /** The app's own id for this patch, the same in every copy. */
        public ?string $externalId = null,
        public ?string $name = null,
        public ?string $notes = null,
        /** @var ?list<PatchHead> by universe and address; null when the version is newer than this server knows */
        public ?array $heads = null,
        /** @var list<?HeadType> in the order of the file; null for one that can't be read, which no head has */
        public array $types = [],
        /** @var ?array{width: int, depth: int} in millimetres, when the file says how large the stage is */
        public ?array $stage = null,
    ) {
    }

    /** @return ?list<int> */
    public function universes(): ?array
    {
        if (null === $this->heads) {
            return null;
        }
        $universes = [];
        foreach ($this->heads as $head) {
            if (null !== $head->universe) {
                $universes[$head->universe] = $head->universe;
            }
        }
        $universes = array_values($universes);
        sort($universes);

        return $universes;
    }

    /** Whether any head has a place, so that there is a plot to draw. */
    public function hasPlot(): bool
    {
        return array_any($this->heads ?? [], static fn (PatchHead $head): bool => $head->hasPlace());
    }
}
