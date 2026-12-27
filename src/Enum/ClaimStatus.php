<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

enum ClaimStatus: string
{
    case Open = 'open';
    case Confirmed = 'confirmed';
    case Refused = 'refused';
}
