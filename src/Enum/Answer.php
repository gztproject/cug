<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

/**
 * What somebody said to being put on a performance. Not having answered is an answer of its own:
 * it is what tells whoever leads the crew to pick up the phone.
 *
 * The values are in the database, so they are never renamed.
 */
enum Answer: string
{
    case Asked = 'asked';
    case Accepted = 'accepted';
    case Declined = 'declined';

    /** A translation key. */
    public function label(): string
    {
        return 'answer.'.$this->value;
    }
}
