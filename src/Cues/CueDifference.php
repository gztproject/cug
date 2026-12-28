<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** What happened to one cue from one version of a show to the next. */
final readonly class CueDifference
{
    public function __construct(
        /** The newer one, or the last one there was. */
        public Cue $cue,
        /** new, gone, moved or changed */
        public string $what,
        /** @var array<string, array{before: string, after: string}> by a translation key */
        public array $facts = [],
    ) {
    }
}
