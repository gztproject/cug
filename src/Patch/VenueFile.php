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
    ) {
    }

    /** @return ?list<int> */
    public function universes(): ?array
    {
        if (null === $this->heads) {
            return null;
        }
        $universes = array_values(array_unique(array_map(static fn (PatchHead $head): int => $head->universe, $this->heads)));
        sort($universes);

        return $universes;
    }
}
