<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Scope;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Patch\PatchHead;
use App\Patch\Plot;
use App\Patch\PlotGroup;
use App\Patch\PlotMark;
use App\Patch\VenueFile;
use App\Stage\Bar;
use App\Stage\PlanBar;
use PHPUnit\Framework\TestCase;

final class PlotTest extends TestCase
{
    private static int $position = 0;

    public function testAPatchWithoutPlacesHasNoPlot(): void
    {
        self::assertNull(Plot::of(new VenueFile(1, heads: [self::head(1, 'Par 1')]), self::space()));
        self::assertNull(Plot::of(new VenueFile(3), self::space()));
    }

    public function testHeadsAreDrawnWhereTheFileSaysTheyAre(): void
    {
        $plot = Plot::of(new VenueFile(2, heads: [
            self::head(1, 'Par 1', x: -2000, y: 1500, bar: 'Cug 1'),
            self::head(2, 'Par 2', x: 2000, y: 1500, bar: 'Cug 1'),
        ]), self::space());

        self::assertNotNull($plot);
        self::assertNotNull($plot->plan);
        // The stage is 10 metres wide, the boom is a metre beside it and has 0.3 m of room: 760 pixels for 11.3 metres.
        self::assertSame(round(760 / 11.3, 4), round($plot->plan->scale, 4));
        $plan = $plot->plan;
        self::assertSame(
            [[$plan->x(-2000), $plan->y(1500), '1', '1.1'], [$plan->x(2000), $plan->y(1500), '2', '1.5']],
            array_map(static fn (PlotMark $mark): array => [$mark->x, $mark->y, $mark->label, $mark->address], $plot->marks),
        );
        // Four metres apart, and above the front edge of the stage.
        self::assertSame(round(4 * 760 / 11.3, 1), round($plot->marks[1]->x - $plot->marks[0]->x, 1));
        self::assertLessThan($plan->edge, $plot->marks[0]->y);
        self::assertSame(0, $plot->unplaced);
    }

    public function testTheStageOfTheFileCountsBeforeTheOneOfTheSpace(): void
    {
        $plot = Plot::of(new VenueFile(2, heads: [self::head(1, 'Par 1', x: 0, y: 1000)], stage: ['width' => 20000, 'depth' => 8000]), self::space());

        self::assertSame(20.0, $plot?->plan?->metresWide);
        // And a space that nobody measured still has a plot, around its heads.
        $plot = Plot::of(new VenueFile(2, heads: [self::head(1, 'Par 1', x: 0, y: 1000)]), new Space(new Venue(new User(), new Scope())));
        self::assertNotNull($plot?->plan);
        self::assertNull($plot->plan->stage);
    }

    public function testTheKindOfTheBarSaysWhatIsFlown(): void
    {
        $plot = Plot::of(new VenueFile(2, heads: [
            self::head(1, 'Na cugu', x: 0, y: 1500, bar: ' cug  1 '),
            // A boom has a name and a height, and stands on the floor all the same.
            self::head(2, 'Na stolpu', x: -6000, y: 2000, z: 3000, bar: 'Stolp levo'),
            // No bar that the space knows: the height says it.
            self::head(3, 'Na tleh', x: 1000, y: 3000, z: 0),
            self::head(4, 'Na galeriji', x: 6000, y: 3000, z: 4000, bar: 'Galerija'),
            self::head(5, 'Kdo ve', x: 3000, y: 3000),
        ]), self::space());

        self::assertNotNull($plot);
        self::assertSame(['flown', 'floor', 'floor', 'flown', 'unknown'], array_map(static fn (PlotMark $mark): string => $mark->sheet, $plot->marks));
        self::assertTrue($plot->hasFlown && $plot->hasFloor);
        // The bars of the space from the audience to the back wall, then the one only the patch knows, then no bar at all.
        self::assertSame(
            [['Cug 1', 'flown', true], ['Stolp levo', 'floor', true], ['Galerija', 'flown', false], [null, 'unknown', false]],
            array_map(static fn (PlotGroup $group): array => [$group->name, $group->sheet, null !== $group->bar], $plot->groups),
        );
    }

    public function testHeadsAtOneSpotShareAMarkAndALineOfNumbers(): void
    {
        $heads = array_map(static fn (int $number): PatchHead => self::head($number, 'Stranska '.$number, x: -6000, y: 2000, z: $number * 500, bar: 'Stolp levo'), [4, 2, 3, 1, 5]);
        $plot = Plot::of(new VenueFile(2, heads: [...$heads, self::head(null, 'Brez številke', address: null, x: -6000, y: 2000, bar: 'Stolp levo')]), self::space());

        self::assertNotNull($plot);
        self::assertCount(1, $plot->marks);
        self::assertSame('1 2 3 +3', $plot->marks[0]->label);
        self::assertNull($plot->marks[0]->address);
        self::assertFalse($plot->marks[0]->isUnpatched());
        self::assertCount(6, $plot->groups[0]->heads);
    }

    public function testAnAddressIsWrittenOnlyWhereThereIsRoomForIt(): void
    {
        $plot = Plot::of(new VenueFile(2, heads: [
            self::head(1, 'Par 1', x: -4000, y: 1500, bar: 'Cug 1'),
            self::head(2, 'Par 2', x: -3800, y: 1500, bar: 'Cug 1'),
            self::head(3, 'Par 3', x: 3000, y: 1500, bar: 'Cug 1'),
            self::head(4, 'Brez naslova', address: null, x: 0, y: 1500, bar: 'Cug 1'),
        ]), self::space());

        self::assertNotNull($plot);
        // 20 cm are 15 pixels: the first two are too near to each other.
        self::assertSame([null, null, '1.9', null], array_map(static fn (PlotMark $mark): ?string => $mark->address, $plot->marks));
        self::assertTrue($plot->marks[3]->isUnpatched());
    }

    public function testAHeadThatOnlyNamesItsBarIsOnTheListAndNotOnTheDrawing(): void
    {
        $plot = Plot::of(new VenueFile(2, heads: [
            self::head(2, 'Desno', x: 2000, y: 1500, bar: 'Cug 1'),
            self::head(3, 'Nekje', bar: 'Cug 1'),
            self::head(1, 'Levo', x: -2000, y: 1500, bar: 'Cug 1'),
        ]), self::space());

        self::assertNotNull($plot);
        self::assertCount(2, $plot->marks);
        self::assertSame(1, $plot->unplaced);
        // From the left to the right as the audience sees it, and the one without a place last.
        self::assertSame(['Levo', 'Desno', 'Nekje'], array_map(static fn (PatchHead $head): string => $head->name, $plot->groups[0]->heads));

        $plot = Plot::of(new VenueFile(2, heads: [self::head(3, 'Nekje', bar: 'Cug 1')]), self::space());
        self::assertNotNull($plot);
        self::assertNull($plot->plan, 'Nothing to draw, and still a list.');
        self::assertCount(1, $plot->groups);
    }

    public function testTheHeadsOfABarAlongTheStageAreListedFromTheAudienceToTheBack(): void
    {
        $space = self::space();
        $space->setBars([...$space->getBars(), Bar::fromArray(['name' => 'Truss levo', 'kind' => 'truss', 'distance' => 4000, 'offset' => -5000, 'length' => 6000, 'angle' => 90, 'height' => 5500])]);
        $plot = Plot::of(new VenueFile(2, heads: [
            self::head(1, 'Zadaj', x: -5000, y: 6000, bar: 'Truss levo'),
            self::head(2, 'Spredaj', x: -5000, y: 1500, bar: 'truss  levo'),
            self::head(3, 'Na sredi', x: -5000, y: 4000, bar: 'Truss levo'),
            self::head(4, 'Brez mesta', bar: 'Truss levo'),
            self::head(5, 'Na cugu', x: 1000, y: 1500, bar: 'Cug 1'),
        ]), $space);

        self::assertNotNull($plot);
        $group = $plot->groups[1];
        self::assertSame('Truss levo', $group->name);
        self::assertTrue($group->bar?->isAlong());
        // All of them are five metres to the left, so that says nothing about their order.
        self::assertSame(['Spredaj', 'Na sredi', 'Zadaj', 'Brez mesta'], array_map(static fn (PatchHead $head): string => $head->name, $group->heads));
        self::assertSame(Plot::FLOWN, $group->sheet);
        // The truss is on the plan with its two ends, and the heads are on it.
        self::assertNotNull($plot->plan);
        $line = array_find($plot->plan->bars, static fn (PlanBar $bar): bool => 'Truss levo' === $bar->bar->name);
        self::assertNotNull($line);
        self::assertSame([$plot->plan->x(-5000), $plot->plan->y(1000), $plot->plan->y(7000)], [$line->x1, $line->y1, $line->y2]);
        self::assertSame($line->x1, $plot->marks[0]->x);
    }

    private static function space(): Space
    {
        return new Space(new Venue(new User(), new Scope()))->setStageWidth('10')->setStageDepth('8')->setBars([
            Bar::fromArray(['name' => 'Stolp levo', 'kind' => 'boom', 'distance' => 2000, 'offset' => -6000, 'height' => 3000]),
            Bar::fromArray(['name' => 'Cug 1', 'kind' => 'fly_bar', 'distance' => 1500, 'height' => 6000]),
        ]);
    }

    private static function head(?int $number, string $name, ?int $address = 0, ?int $x = null, ?int $y = null, ?int $z = null, ?string $bar = null): PatchHead
    {
        // Four channels each, one after the other, unless it has no address.
        $address = 0 === $address ? 1 + 4 * (($number ?? 1) - 1) : $address;

        return new PatchHead($number, $name, 'RGBW', null, null === $address ? null : 1, $address, 4, self::$position++, 0, $x, $y, $z, $bar);
    }
}
