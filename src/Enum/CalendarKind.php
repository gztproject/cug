<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What a shared calendar is about. */
enum CalendarKind: string
{
    /** Every event in it is a performance of one show, whatever it is called. */
    case Show = 'show';
    /** Anything a crew does. The show is in the title of each event. */
    case Crew = 'crew';
}
