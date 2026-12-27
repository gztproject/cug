<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** The upper level of the equipment tree, in the order in which it is shown. */
enum EquipmentGroup: string
{
    case Sound = 'sound';
    case Light = 'light';
    case Video = 'video';
    case Other = 'other';
}
