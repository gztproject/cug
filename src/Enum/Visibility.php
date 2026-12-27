<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** Who can see a record. Nothing is ever visible without signing in. */
enum Visibility: string
{
    /** Every signed-in user, whatever their crew. */
    case Everyone = 'everyone';
    /** Members of the crew that keeps the record. */
    case Crew = 'crew';
    /** Only the user who owns the record. */
    case Owner = 'owner';
}
