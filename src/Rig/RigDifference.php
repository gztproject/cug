<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

use App\Patch\PatchHead;

/** A light that isn't the same in a rig and in a patch, or is only in one of them. */
final readonly class RigDifference
{
    public function __construct(public ?RigFixture $fixture, public ?PatchHead $head)
    {
    }

    /** address, number, not_in_patch or not_in_rig */
    public function what(): string
    {
        return match (true) {
            null === $this->head => 'not_in_patch',
            null === $this->fixture => 'not_in_rig',
            \in_array([$this->head->universe, $this->head->address], $this->fixture->addresses, true) => 'number',
            default => 'address',
        };
    }
}
