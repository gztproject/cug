<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity\Contract;

use App\Entity\Show;
use App\Entity\Venue;

/** A record that hangs on something else. It is seen by whoever can see the record itself and everything in getHomes(). */
interface Attached extends Scoped
{
    /** @return non-empty-list<Venue|Show> what somebody has to see before they can see this record */
    public function getHomes(): array;
}
