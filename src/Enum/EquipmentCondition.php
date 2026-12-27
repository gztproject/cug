<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

enum EquipmentCondition: string
{
    case Unknown = 'unknown';
    case Good = 'good';
    case Worn = 'worn';
    case Faulty = 'faulty';
}
