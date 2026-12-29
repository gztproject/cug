<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/** The ways in which something is told. */
enum NoticeChannel: string
{
    /** A notification on the devices where the person turned them on. */
    case Push = 'push';
    case Mail = 'mail';

    public function label(): string
    {
        return 'notice.channel_'.$this->value;
    }
}
