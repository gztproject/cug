<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** Another cue that a cue does something with. */
final readonly class CueTarget
{
    public function __construct(
        /** Its place in the list, counted from 1. Null when there is no such cue. */
        public ?int $position,
        /** What happens to it, as the program calls it: Start, FadeOutStop, ... */
        public string $action,
        /** Started, Paused, Stopped or Ended: only when this happens to the cue. Null for what the cue itself does. */
        public ?string $when = null,
    ) {
    }
}
