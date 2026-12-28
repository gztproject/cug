<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

/**
 * A rig seen flat, from above or from the front, as numbers for an SVG. In centimetres, so that they stay short.
 *
 * The specification doesn't say where the audience is. The files that were tried have it on the
 * negative side, so it is at the bottom when seen from above.
 */
final readonly class RigView
{
    private function __construct(
        public int $left,
        public int $top,
        public int $width,
        public int $height,
        /** Of a fixture. */
        public float $radius,
        /** @var list<array{kind: string, points: string}> the farthest first */
        public array $shapes,
        /** @var list<array{fixture: RigFixture, x: int, y: int, toX: int, toY: int, label: string}> */
        public array $fixtures,
    ) {
    }

    public static function fromAbove(Rig $rig): ?self
    {
        return self::draw($rig, static fn (int|float $x, int|float $y, int|float $z): array => [$x / 10, -$y / 10, $z]);
    }

    public static function fromTheFront(Rig $rig): ?self
    {
        return self::draw($rig, static fn (int|float $x, int|float $y, int|float $z): array => [$x / 10, -$z / 10, -$y], ground: true);
    }

    /** @param \Closure(int|float, int|float, int|float): array{float|int, float|int, float|int} $see across, down and how near */
    private static function draw(Rig $rig, \Closure $see, bool $ground = false): ?self
    {
        $places = array_map(static fn (RigFixture $fixture): array => $see(...$fixture->at), $rig->fixtures);
        $shapes = [];
        foreach ($rig->shapes as $shape) {
            $corners = array_map(static fn (array $corner): array => $see(...$corner), $shape->corners);
            $near = $corners[0][2];
            foreach ($corners as $corner) {
                $near = max($near, $corner[2]);
            }
            $shapes[] = ['kind' => $shape->kind, 'near' => $near, 'corners' => $corners];
        }
        // The lights decide what is in the picture. A delay tower far away would make everything else tiny.
        $around = [] !== $places ? $places : array_merge(...array_column($shapes, 'corners'));
        if ([] === $around) {
            return null;
        }
        [$west, $north] = $around[0];
        [$east, $south] = $around[0];
        foreach ($ground ? [...$around, [$west, 0]] : $around as $place) {
            $west = min($west, $place[0]);
            $east = max($east, $place[0]);
            $north = min($north, $place[1]);
            $south = max($south, $place[1]);
        }
        $margin = max(100, 0.08 * max($east - $west, $south - $north));
        $left = (int) floor($west - $margin);
        $top = (int) floor($north - $margin);
        $width = (int) ceil($east + $margin) - $left;
        $height = (int) ceil($south + ($ground ? 30 : $margin)) - $top;
        $radius = round(max($width, $height) / 110, 1);

        usort($shapes, static fn (array $a, array $b): int => $a['near'] <=> $b['near']);
        $outlines = [];
        foreach ($shapes as $shape) {
            $outline = self::outline($shape['corners']);
            if ([] !== $outline && max(array_column($outline, 0)) >= $left && min(array_column($outline, 0)) <= $left + $width && max(array_column($outline, 1)) >= $top && min(array_column($outline, 1)) <= $top + $height) {
                $outlines[] = ['kind' => $shape['kind'], 'points' => implode(' ', array_map(static fn (array $point): string => round($point[0]).','.round($point[1]), $outline))];
            }
        }

        $rows = [];
        foreach ($places as [$x, $y]) {
            $rows[(int) floor($y / (2 * $radius))][] = $x;
        }
        $labelled = [];
        $fixtures = [];
        foreach ($rig->fixtures as $index => $fixture) {
            [$x, $y] = $places[$index];
            [$beamX, $beamY] = $see(...$fixture->beam);
            $label = '' === $fixture->id || mb_strlen($fixture->id) > 6 ? '' : $fixture->id;
            $reach = $radius * (1.6 + 0.7 * mb_strlen($label));
            // A number is left out where another light would cover it.
            $row = (int) floor($y / (2 * $radius));
            foreach ('' === $label ? [] : [...$rows[$row - 1] ?? [], ...$rows[$row], ...$rows[$row + 1] ?? []] as $otherX) {
                if ($otherX > $x && $otherX - $x < 2 * $reach) {
                    $label = '';
                    break;
                }
            }
            // Of two numbers that would cover each other, only one is written.
            foreach ('' === $label ? [] : $labelled as [$otherX, $otherY, $otherReach]) {
                if (abs($otherX - $x) < $reach + $otherReach && abs($otherY - $y) < 2.4 * $radius) {
                    $label = '';
                    break;
                }
            }
            if ('' !== $label) {
                $labelled[] = [$x, $y, $reach];
            }
            $fixtures[] = ['fixture' => $fixture, 'x' => (int) round($x), 'y' => (int) round($y), 'toX' => (int) round($x + 30 * $beamX * $radius), 'toY' => (int) round($y + 30 * $beamY * $radius), 'label' => $label];
        }

        return new self($left, $top, $width, $height, $radius, $outlines, $fixtures);
    }

    /**
     * The line around some points.
     *
     * @param list<array{float|int, float|int, float|int}> $points
     *
     * @return list<array{float|int, float|int}>
     */
    private static function outline(array $points): array
    {
        $flat = array_map(static fn (array $point): array => [$point[0], $point[1]], $points);
        sort($flat);

        return [...self::side($flat), ...self::side(array_reverse($flat))];
    }

    /**
     * Half of the line around: the points where it bends one way only.
     *
     * @param list<array{float|int, float|int}> $points
     *
     * @return list<array{float|int, float|int}>
     */
    private static function side(array $points): array
    {
        $line = [];
        foreach ($points as $point) {
            while (\count($line) > 1) {
                $a = $line[\count($line) - 2];
                $b = $line[\count($line) - 1];
                if (($b[0] - $a[0]) * ($point[1] - $a[1]) - ($b[1] - $a[1]) * ($point[0] - $a[0]) > 0) {
                    break;
                }
                array_pop($line);
            }
            $line[] = $point;
        }
        array_pop($line);

        return $line;
    }
}
