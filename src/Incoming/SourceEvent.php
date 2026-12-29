<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

/** One event as a shared calendar has it, with days and times in the site's time zone. */
final readonly class SourceEvent
{
    /**
     * @param string              $key    the same each time that the calendar is read, also when the event moves
     * @param string              $series the same for every event of one that repeats
     * @param ?\DateTimeImmutable $endsOn only when it goes on for several days
     */
    public function __construct(
        public string $key,
        public string $series,
        public string $title,
        public ?string $location,
        public ?string $description,
        public \DateTimeImmutable $startsOn,
        public ?\DateTimeImmutable $endsOn,
        public ?\DateTimeImmutable $startTime,
        public ?\DateTimeImmutable $endTime,
    ) {
    }
}
