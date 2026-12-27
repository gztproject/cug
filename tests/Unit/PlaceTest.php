<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Map\Place;
use PHPUnit\Framework\TestCase;

final class PlaceTest extends TestCase
{
    public function testDistancesAreRight(): void
    {
        $ljubljana = new Place('lj', 'A', null, 46.0511, 14.5051);
        self::assertEqualsWithDelta(105.0, $ljubljana->distanceTo(new Place('mb', 'B', null, 46.5547, 15.6459)), 2.0);
        self::assertSame(0.0, $ljubljana->distanceTo($ljubljana));
    }

    public function testNearestFirstAndNeverItself(): void
    {
        $here = new Place('1', 'Tu', null, 46.0, 14.5);
        $places = [new Place('2', 'Daleč', null, 48.0, 14.5), new Place('3', 'Dlje', null, 46.2, 14.5), new Place('4', 'Blizu', null, 46.1, 14.5), $here];

        self::assertSame(['Blizu', 'Dlje'], array_map(static fn (Place $place): string => $place->name, $here->nearest($places, within: 60, limit: 5)));
        self::assertCount(1, $here->nearest($places, within: 60, limit: 1));
    }
}
