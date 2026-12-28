<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** What App\Cues\ShowFileReader found in a show. For display only: the file itself is what is kept and passed on. */
final readonly class ShowFile
{
    public function __construct(
        /** Of the program that saved it. */
        public ?string $version,
        /** Buttons in any order, instead of a list from top to bottom. */
        public bool $isCart,
        /** @var list<Cue> in the order of the program */
        public array $cues,
    ) {
    }

    public function at(?int $position): ?Cue
    {
        return null === $position ? null : $this->cues[$position - 1] ?? null;
    }
}
