<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** What a media cue plays. The recording isn't in the show file, only where it was. */
final readonly class CueAudio
{
    public function __construct(
        /** As in the file, but readable. Empty when none was chosen. */
        public string $path,
        /** In the folder of the show or below it, so that it comes along when the folder is copied. */
        public bool $isInside,
        /** In decibels, where 0 is as recorded. Null for silence. */
        public ?float $volume = 0.0,
        /** -1 for ever. */
        public int $loop = 0,
        /** In milliseconds from the beginning, 0 when not set. */
        public int $start = 0,
        public int $stop = 0,
    ) {
    }

    public function name(): string
    {
        return basename(str_replace('\\', '/', $this->path));
    }
}
