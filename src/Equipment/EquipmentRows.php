<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Equipment;

use App\Exchange\EquipmentRecord;
use App\Exchange\Problem;

/** What a table has in it. */
final readonly class EquipmentRows
{
    /**
     * @param list<EquipmentRecord> $records  the rows that can be used
     * @param list<Problem>         $problems of the others, with the number of the row
     * @param list<string>          $ignored  headings that mean nothing here
     */
    public function __construct(public array $records, public array $problems, public array $ignored)
    {
    }
}
