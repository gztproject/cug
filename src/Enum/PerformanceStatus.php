<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/**
 * How sure a date is. An option is held for the show and may still fall away; a cancelled one stays where it was,
 * so that whoever looks for it finds out what became of it.
 *
 * The values are in the database and in exchange files, so they are never renamed.
 */
enum PerformanceStatus: string
{
    case Option = 'option';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    /** A translation key. */
    public function label(): string
    {
        return 'performance.status_'.$this->value;
    }
}
