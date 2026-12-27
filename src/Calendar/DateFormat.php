<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Calendar;

/**
 * How days and times look everywhere, in every language: 27. 12. 2026, 14:30.
 * In templates, "|date" writes a day and "|date(date_and_time)" both.
 */
final class DateFormat
{
    public const string DAY = 'j. n. Y';
    public const string TIME = 'H:i';
    public const string DAY_AND_TIME = self::DAY.', '.self::TIME;
}
