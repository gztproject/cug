<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

enum FeedbackVerdict: string
{
    /** "Yes, this is still how it is." */
    case Current = 'current';
    /** "Something is different now." */
    case Changed = 'changed';
}
