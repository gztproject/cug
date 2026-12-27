<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** What a user may do in one crew. Each may do everything that the ones before it may. */
enum CrewRole: string
{
    case Viewer = 'viewer';
    case Editor = 'editor';
    /** Also looks after the people in this crew, and speaks for it when it claims a venue. */
    case Administrator = 'admin';

    public function includes(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::Viewer => 1,
            self::Editor => 2,
            self::Administrator => 3,
        };
    }
}
