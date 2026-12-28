<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** Something in a show that is better looked at before the performance. */
final readonly class CueWarning
{
    public function __construct(
        public Cue $cue,
        /** A translation key. */
        public string $message,
        /** @var array<string, string> */
        public array $parameters = [],
    ) {
    }
}
