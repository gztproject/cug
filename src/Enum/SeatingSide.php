<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** Where a part of the auditorium is, for somebody in it who looks at the stage. */
enum SeatingSide: string
{
    case Centre = 'centre';
    case Left = 'left';
    case Right = 'right';

    public function label(): string
    {
        return 'seating.side_'.$this->value;
    }
}
