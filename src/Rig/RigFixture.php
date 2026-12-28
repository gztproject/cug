<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

/** One light in a rig. */
final readonly class RigFixture
{
    public function __construct(
        /** Its place in the file, counted from 1. */
        public int $position,
        /** What the console calls it, often a number. Empty when nobody gave it one. */
        public string $id,
        public string $name,
        /** Of the GDTF file, as "Manufacturer@Type". */
        public string $type,
        public string $mode,
        public string $layer,
        /** The bar or truss it belongs to, when the file says so. */
        public string $hangsOn,
        /** @var array{int, int, int} in millimetres: to the right, to the back, up */
        public array $at,
        /** @var array{float, float, float} where it shines when nothing moves it */
        public array $beam,
        /** @var list<array{int, int}> universe and address */
        public array $addresses,
    ) {
    }

    public function typeName(): string
    {
        [$maker, $type] = [...explode('@', $this->type, 3), ''];

        return '' === $type ? $maker : $type;
    }

    public function maker(): string
    {
        return str_contains($this->type, '@') ? explode('@', $this->type, 2)[0] : '';
    }
}
