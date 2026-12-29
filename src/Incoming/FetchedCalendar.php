<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

final readonly class FetchedCalendar
{
    /** @param ?string $contents null when nothing has changed since the last time */
    public function __construct(
        public ?string $contents,
        public ?string $etag,
    ) {
    }
}
