<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

/** Something in a rig that is no light, as the box around it. */
final readonly class RigShape
{
    public function __construct(
        /** object, truss, support, screen or projector */
        public string $kind,
        public string $name,
        public string $layer,
        /** @var list<array{int, int, int}> eight corners. The number of one says in binary which side it is on. */
        public array $corners,
    ) {
    }
}
