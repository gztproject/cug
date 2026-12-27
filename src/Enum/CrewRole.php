<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What a user may do with the records of one crew. */
enum CrewRole: string
{
    case Viewer = 'viewer';
    case Editor = 'editor';
}
