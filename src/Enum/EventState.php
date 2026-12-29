<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What became of an event from a shared calendar. The first three wait for whoever leads the crew. */
enum EventState: string
{
    case New = 'new';
    /** Confirmed before, but the calendar says something else now. */
    case Changed = 'changed';
    /** Confirmed before, and no longer in the calendar. */
    case Gone = 'gone';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public const array WAITING = [self::New, self::Changed, self::Gone];

    public function isWaiting(): bool
    {
        return \in_array($this, self::WAITING, true);
    }
}
