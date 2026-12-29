<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** Why a shared calendar can't be read. */
enum CalendarProblem: string
{
    case NotAnAddress = 'not_an_address';
    /** One of this site's own. It would put everything in twice. */
    case Own = 'own';
    /** Google's page for a calendar that isn't public. Its owner has another address, which works. */
    case NotShared = 'not_shared';
    case NotFound = 'not_found';
    case Refused = 'refused';
    case Unreachable = 'unreachable';
    case NotACalendar = 'not_a_calendar';
    case TooBig = 'too_big';
    /** APP_SECRET has changed, so the address in the database can't be read any more. */
    case AddressLost = 'address_lost';
}
