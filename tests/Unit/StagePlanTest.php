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
        self::assertSame([64.0, 320.0, 128.0, true], [$second->x1, $second->x2, $second->y1, $second->isMeasured]);
        // Nobody said how long it is, so it reaches from wall to wall.
        self::assertSame([0.0, 320.0, 224.0, false], [$first->x1, $first->x2, $first->y1, $first->isMeasured]);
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
        self::assertGreaterThan($plan->edge, $plan->bars[1]->y1);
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
        self::assertGreaterThan($plan->bars[0]->y1, $plan->edge);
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

    /** A truss by each side wall: the distance and the offset say where its middle is. */
    public function testABarThatIsTurnedByNinetyDegreesRunsAlongTheStage(): void
    {
        $plan = Plan::of(10.0, 8.0, [
            self::bar('Truss levo', 'truss', distance: 4000, length: 6000, offset: -5000, angle: 90),
            self::bar('Truss desno', 'truss', distance: 4000, length: 6000, offset: 5000, angle: -90),
            self::bar('Cug 1', distance: 1000),
        ]);

        self::assertNotNull($plan);
        self::assertSame(32.0, $plan->scale);
        [$left, $right, $across] = $plan->bars;
        // From one metre behind the edge to seven, at the wall. The end nearer to the audience is the first.
        self::assertSame([0.0, 224.0, 0.0, 32.0], [$left->x1, $left->y1, $left->x2, $left->y2]);
        self::assertSame([320.0, 224.0, 320.0, 32.0], [$right->x1, $right->y1, $right->x2, $right->y2], 'Minus 90 is the same bar as 90.');
        self::assertFalse($left->isSpot());
        self::assertTrue($left->isMeasured);
        // The name runs along it from the bottom up, at its outer side: left of the left one, right of the right one.
        self::assertSame([-90, 0.0, 128.0], [$left->nameTurn, $left->middleX(), $left->middleY()]);
        self::assertSame([0.0, 123.0], [$left->nameX, $left->nameY]);
        self::assertSame([320.0, 141.0], [$right->nameX, $right->nameY]);
        self::assertSame(18.0, $plan->namesLeft);
        // The names of the bars across the stage move out of its way.
        self::assertNull($across->nameTurn);
        self::assertSame(346.0, $across->nameX);
        self::assertGreaterThan(18 + 40, $plan->names);
    }

    public function testTheNameOfATrussJustInsideTheEdgeIsWrittenOutsideOfTheStage(): void
    {
        $plan = Plan::of(10.0, 8.0, [
            self::bar('Truss levo', 'truss', distance: 4000, length: 6000, offset: -4750, angle: 90),
            self::bar('Truss desno', 'truss', distance: 4000, length: 6000, offset: 4750, angle: 90),
            self::bar('Truss box', 'truss', distance: 4000, length: 4000, offset: -3000, angle: 90),
        ]);

        self::assertNotNull($plan);
        // At one distance they come from the left to the right.
        [$left, $box, $right] = $plan->bars;
        // A quarter of a metre inside is 8 pixels: the letters would stand on the edge of the stage, so they go past it.
        self::assertSame([8.0, 128.0 - 5 - 8], [$left->x1, $left->nameY]);
        self::assertSame([312.0, 128.0 + 13 + 8], [$right->x1, $right->nameY]);
        self::assertSame(18.0, $plan->namesLeft);
        self::assertSame(18.0, $plan->names);
        // Two metres inside there is room beside the bar itself.
        self::assertSame([64.0, 123.0], [$box->x1, $box->nameY]);
    }

    public function testABarAtAnAngleKeepsItsLengthAndMakesThePlanLarger(): void
    {
        // Three by four by five: a bar of ten metres, turned so that it goes eight to the right and six to the back.
        $angle = (int) round(rad2deg(atan2(6, 8)));
        $plan = Plan::of(null, null, [self::bar('Poševni', 'truss', distance: 0, length: 10000, angle: $angle)]);

        self::assertNotNull($plan);
        $line = $plan->bars[0];
        self::assertEqualsWithDelta(8.0, ($line->x2 - $line->x1) / $plan->scale, 0.05);
        self::assertEqualsWithDelta(6.0, ($line->y1 - $line->y2) / $plan->scale, 0.05);
        self::assertSame(-37, $line->nameTurn);
        // It only leans, so its name is above it.
        self::assertLessThan($line->middleY(), $line->nameY);
    }

    /** Without a length it is as long as the stage is deep, like one across is as long as the stage is wide. */
    public function testATurnedBarOfNoLengthRunsFromTheEdgeToTheBackWall(): void
    {
        $plan = Plan::of(10.0, 8.0, [self::bar('Lestev', 'truss', distance: 4000, offset: 3000, angle: 90)]);

        self::assertNotNull($plan);
        self::assertSame([$plan->y(0), $plan->y(8000), false], [$plan->bars[0]->y1, $plan->bars[0]->y2, $plan->bars[0]->isMeasured]);
    }

    /** A boom is one spot, so a turn says nothing about it. */
    public function testASpotCannotBeTurned(): void
    {
        $boom = self::bar('Stolp', 'boom', distance: 2000, offset: -3000, angle: 90);

        self::assertFalse($boom->isTurned());
        self::assertNull($boom->toArray()['angle']);
        self::assertNull(self::bar('Cug', angle: 0)->toArray()['angle'], 'Nothing and 0 are the same.');
        self::assertSame(90, self::bar('Truss', 'truss', angle: -90)->toMetres()['angle']);
        self::assertSame(-45, self::bar('Truss', 'truss', angle: -45)->toArray()['angle']);
        self::assertTrue(Plan::of(10.0, 8.0, [$boom])?->bars[0]->isSpot());
    }

    public function testWhereAPlaceIsAlongABar(): void
    {
        $along = self::bar('Truss levo', 'truss', distance: 4000, offset: -5000, angle: 90);
        $across = self::bar('Cug 2', distance: 4000, offset: 1000);

        self::assertSame(-2500.0, $along->along(-5000, 1500), 'Towards the audience from its middle.');
        self::assertSame(2000.0, $along->along(-4800, 6000), 'Beside it counts as on it.');
        self::assertSame(-3000.0, $across->along(-2000, 4000));
    }

    private static function bar(string $name, string $kind = 'fly_bar', ?int $distance = null, ?int $length = null, ?int $offset = null, ?int $angle = null): Bar
    {
        return Bar::fromArray(['name' => $name, 'kind' => $kind, 'distance' => $distance, 'length' => $length, 'offset' => $offset, 'angle' => $angle]);
    }
}
