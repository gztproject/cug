<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Stage\Bar;
use App\Stage\Plan;
use App\Stage\PlanBar;
use PHPUnit\Framework\TestCase;

final class StagePlanTest extends TestCase
{
    public function testAMeasuredStageFillsThePlanAndIsCountedFromTheMiddleOfItsFrontEdge(): void
    {
        $plan = Plan::of(10.0, 8.0, [], maxWidth: 320, maxHeight: 260);

        self::assertNotNull($plan);
        // 32 pixels for a metre: the width is what limits it.
        self::assertSame([32.0, 320.0, 256.0], [$plan->scale, $plan->width, $plan->height]);
        self::assertSame(['x' => 0.0, 'y' => 0.0, 'width' => 320.0, 'height' => 256.0], $plan->stage);
        self::assertSame([160.0, 256.0], [$plan->centre, $plan->edge]);
        self::assertSame([160.0, 256.0], [$plan->x(0), $plan->y(0)]);
        self::assertSame([192.0, 224.0], [$plan->x(1000), $plan->y(1000)]);
        self::assertSame([10.0, 8.0], [$plan->metresWide, $plan->metresDeep]);
    }

    public function testNothingIsDrawnWhereNothingIsMeasured(): void
    {
        self::assertNull(Plan::of(null, null, []));
        self::assertNull(Plan::of(10.0, null, [self::bar('Cug 1')]));
        self::assertNotNull(Plan::of(null, null, [], [[1000, 2000]]));
    }

    public function testABarLiesAcrossTheStageWhereItHangs(): void
    {
        $plan = Plan::of(10.0, 8.0, [
            self::bar('Cug 2', distance: 4000, length: 8000, offset: 1000),
            self::bar('Cug 1', distance: 1000),
            self::bar('Nekje'),
        ]);

        self::assertNotNull($plan);
        // From the back wall to the audience, as they are on the page. The one that nobody measured isn't there.
        self::assertSame(['Cug 2', 'Cug 1'], array_map(static fn (PlanBar $line): string => $line->bar->name, $plan->bars));
        [$second, $first] = $plan->bars;
        self::assertSame([64.0, 320.0, 128.0, true], [$second->x1, $second->x2, $second->y, $second->isMeasured]);
        // Nobody said how long it is, so it reaches from wall to wall.
        self::assertSame([0.0, 320.0, 224.0, false], [$first->x1, $first->x2, $first->y, $first->isMeasured]);
        self::assertFalse($first->isSpot());
        self::assertGreaterThan(40, $plan->names);
    }

    public function testWhatIsOutsideOfTheStageMakesThePlanLarger(): void
    {
        $plan = Plan::of(10.0, 8.0, [self::bar('Most', 'bridge', distance: -2000, length: 6000), self::bar('Stolp levo', 'boom', distance: 2000, offset: -6000, length: 3000)]);

        self::assertNotNull($plan);
        // 0.3 m of room in front of the bridge and beside the boom.
        self::assertSame(round(260 / 10.3, 4), round($plan->scale, 4));
        self::assertNotNull($plan->stage);
        self::assertGreaterThan(0, $plan->stage['x']);
        self::assertGreaterThan($plan->edge, $plan->bars[1]->y);
        // A boom is one spot, whatever length it was given, and its name is on its outer side.
        $boom = $plan->bars[0];
        self::assertTrue($boom->isSpot());
        self::assertTrue($boom->isNamedLeft);
        self::assertGreaterThan(0, $plan->namesLeft);
    }

    public function testBarsWithoutAStageAreDrawnAroundTheEdgeTheyAreMeasuredFrom(): void
    {
        $plan = Plan::of(null, null, [self::bar('Cug 1', distance: 3000), self::bar('Stojalo', 'stand', distance: 1000, offset: 2000)]);

        self::assertNotNull($plan);
        self::assertNull($plan->stage);
        self::assertNull($plan->metresWide);
        // Six metres for a bar of unknown length, and half a metre of room on every side.
        self::assertSame(round(320 / 7, 4), round($plan->scale, 4));
        self::assertGreaterThan($plan->bars[0]->y, $plan->edge);
        self::assertSame($plan->x(2000), $plan->bars[1]->x1);
    }

    public function testNamesThatWouldBeWrittenOverEachOtherAreLeftOut(): void
    {
        $bars = array_map(static fn (int $number): Bar => self::bar('Cug '.$number, distance: $number * 200), range(1, 20));
        $plan = Plan::of(10.0, 8.0, $bars);

        self::assertNotNull($plan);
        self::assertCount(20, $plan->bars);
        $named = array_values(array_filter($plan->bars, static fn (PlanBar $line): bool => $line->isNamed));
        // 6.4 pixels apart, so every third one has room for its name.
        self::assertSame(['Cug 20', 'Cug 17', 'Cug 14'], array_map(static fn (PlanBar $line): string => $line->bar->name, \array_slice($named, 0, 3)));
    }

    private static function bar(string $name, string $kind = 'fly_bar', ?int $distance = null, ?int $length = null, ?int $offset = null): Bar
    {
        return Bar::fromArray(['name' => $name, 'kind' => $kind, 'distance' => $distance, 'length' => $length, 'offset' => $offset]);
    }
}
