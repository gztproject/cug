<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Enum\CalendarProblem;

/** Never with the address in it, because that is a secret. */
final class CalendarUnreadable extends \RuntimeException
{
    public function __construct(public readonly CalendarProblem $problem)
    {
        parent::__construct('A shared calendar can\'t be read: '.$problem->value);
    }
}
