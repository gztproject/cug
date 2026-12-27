<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** The part of a venue that a piece of feedback is about. */
enum VenueTopic: string
{
    case Address = 'address';
    case Access = 'access';
    case Stage = 'stage';
    case Power = 'power';
    case Rigging = 'rigging';
    case Equipment = 'equipment';
    case Contacts = 'contacts';
    case Other = 'other';
}
