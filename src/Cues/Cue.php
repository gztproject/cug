<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** One cue of a Linux Show Player show. */
final readonly class Cue
{
    /** @param list<CueTarget> $targets */
    public function __construct(
        public string $id,
        /** Its place in the list, counted from 1. */
        public int $position,
        /** What the program calls it: GstMediaCue, IndexActionCue, ... */
        public string $type,
        public string $name,
        /** What somebody wrote beside it, often the line it follows. */
        public string $text,
        /** In seconds. */
        public float $preWait,
        public float $postWait,
        /** DoNothing, TriggerAfterWait, TriggerAfterEnd, SelectAfterWait or SelectAfterEnd. */
        public string $next,
        /** In milliseconds, 0 when it has none. */
        public int $duration,
        /** In seconds. */
        public float $fadeIn,
        public float $fadeOut,
        public string $startAction,
        public string $stopAction,
        /** The colour of its line, as #rrggbb. */
        public ?string $colour,
        public ?CueAudio $audio,
        public array $targets,
        /** What only this type has: a command, a message, a place in the recording. */
        public string $detail = '',
    ) {
    }

    public function isCommand(): bool
    {
        return 'CommandCue' === $this->type;
    }

    public function triggersNext(): bool
    {
        return \in_array($this->next, ['TriggerAfterWait', 'TriggerAfterEnd'], true);
    }
}
