<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What lights hang or stand on. */
enum BarKind: string
{
    case FlyBar = 'fly_bar';
    case Truss = 'truss';
    case Bridge = 'bridge';
    case Boom = 'boom';
    case Stand = 'stand';
    case Floor = 'floor';

    public function label(): string
    {
        return 'bar.kind_'.$this->value;
    }

    /** Whether what is on it hangs above the stage. A boom has a name too, and stands on the floor. */
    public function isFlown(): bool
    {
        return \in_array($this, [self::FlyBar, self::Truss, self::Bridge], true);
    }

    /** One spot on a plan, whatever length somebody gave it. */
    public function isSpot(): bool
    {
        return \in_array($this, [self::Boom, self::Stand], true);
    }
}
