<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** Where a show is in its life. The last stage, archived, is a date, as with every other record. */
enum ShowStatus: string
{
    case Planned = 'planned';
    case Active = 'active';
}
