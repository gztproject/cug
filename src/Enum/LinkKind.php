<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What a link at a venue leads to. The exchange format uses the same words. */
enum LinkKind: string
{
    case Plan = 'plan';
    case Seating = 'seating';
    case Technical = 'technical';
    case Equipment = 'equipment';
    case ThreeD = '3d';
    case Rental = 'rental';
    case Photo = 'photo';
    case Other = 'other';
}
