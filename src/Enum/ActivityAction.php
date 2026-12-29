<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

enum ActivityAction: string
{
    case Created = 'created';
    case Changed = 'changed';
    case Published = 'published';
    case Imported = 'imported';
    case Archived = 'archived';
    case Restored = 'restored';
    case Deleted = 'deleted';
    /** By email, to somebody outside. */
    case Sent = 'sent';
}
