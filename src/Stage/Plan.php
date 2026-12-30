<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Stage;

/**
 * A stage seen from above with its bars, to scale and ready to be drawn: in pixels, audience at the bottom.
 *
 * Everything is measured from the middle of the front edge of the stage, so the plan also works where
 * nobody has measured the stage itself.
 */
final readonly class Plan
{
    /** Metres. A bar of unknown length where nobody knows how wide the stage is. */
    private const float NOMINAL = 6.0;
    /** Pixels between two names, so that they can be read. */
    private const float LINE = 13.0;
    /** Pixels that a name beside a bar takes, with the gap between the two. */
    private const float BESIDE = 18.0;
    /** Degrees from which a bar runs more along the stage than across it, for where its name goes. */
    private const int STEEP = 60;

    /**
     * @param ?array{x: float, y: float, width: float, height: float} $stage null where nobody measured it
     * @param list<PlanBar>                                           $bars
     */
    private function __construct(
        /** Pixels for a metre. */
        public float $scale,
        public float $width,
        public float $height,
        public ?array $stage,
        /** Where the middle of the stage is, from the left. */
        public float $centre,
        /** Where the front edge of the stage is, from the top. */
        public float $edge,
        public array $bars,
        /** Room that the names of the bars need at the right. */
        public float $names,
        /** The same at the left, where the names of booms at that side are. */
        public float $namesLeft,
        /** Metres, null where nobody measured the stage. */
        public ?float $metresWide,
        public ?float $metresDeep,
        private float $left,
        private float $back,
    ) {
    }

    /**
     * @param ?float                $width  of the stage in metres
     * @param ?float                $depth  the same
     * @param list<Bar>             $bars
     * @param list<array{int, int}> $points what else has to fit, as millimetres to the right and to the back
     */
    public static function of(?float $width, ?float $depth, array $bars, array $points = [], float $maxWidth = 320, float $maxHeight = 260): ?self
    {
        $isMeasured = $width > 0 && $depth > 0;
        $half = $isMeasured ? $width / 2 : 0.0;
        // Metres: left, right, front, back.
        $box = $isMeasured ? [-$half, $half, 0.0, (float) $depth] : null;
        $grow = static function (float $x, float $y) use (&$box): void {
            $box = null === $box ? [$x, $x, $y, $y] : [min($box[0], $x), max($box[1], $x), min($box[2], $y), max($box[3], $y)];
        };
        $lines = [];
        foreach ($bars as $bar) {
            if (null === $bar->distance) {
                continue;
            }
            $middle = [($bar->offset ?? 0) / 1000, $bar->distance / 1000];
            $isSpot = $bar->kind->isSpot() || (null === $bar->length && !$bar->kind->isFlown());
            $reach = match (true) {
                $isSpot => 0.0,
                null !== $bar->length => $bar->length / 2000,
                // Nobody said how long it is: as wide as the stage, or as deep for one that is turned.
                $isMeasured => $bar->isTurned() ? $depth / 2 : $half,
                default => self::NOMINAL / 2,
            };
            [$across, $away] = $bar->direction();
            $from = [$middle[0] - $reach * $across, $middle[1] - $reach * $away];
            $to = [$middle[0] + $reach * $across, $middle[1] + $reach * $away];
            $lines[] = [$bar, $from, $to, $middle, $isSpot || null !== $bar->length, !$isSpot && $bar->isTurned()];
            $grow(...$from);
            $grow(...$to);
        }
        foreach ($points as [$x, $y]) {
            $grow($x / 1000, $y / 1000);
        }
        if (null === $box) {
            return null;
        }
        if (!$isMeasured) {
            // The edge of the stage is what everything is measured from, so it is always there.
            $grow(0.0, 0.0);
        }
        [$left, $right, $front, $back] = $box;
        // Room around what is outside of the stage, so that it doesn't touch the border.
        $margin = $isMeasured ? 0.3 : 0.5;
        $left -= $left < -$half || !$isMeasured ? $margin : 0;
        $right += $right > $half || !$isMeasured ? $margin : 0;
        $front -= $front < 0 || !$isMeasured ? $margin : 0;
        $back += !$isMeasured || $back > $depth ? $margin : 0;
        $scale = min($maxWidth / max($right - $left, 1.0), $maxHeight / max($back - $front, 1.0));
        $x = static fn (float $metres): float => round(($metres - $left) * $scale, 1);
        $y = static fn (float $metres): float => round(($back - $metres) * $scale, 1);

        // From the back wall to the audience, so that of two names at one height the one further back is kept.
        usort($lines, static fn (array $a, array $b): int => [$b[3][1], $a[2][0]] <=> [$a[3][1], $b[2][0]]);
        $drawn = [];
        $all = round(($right - $left) * $scale, 1);
        $room = ['left' => 0.0, 'right' => 0.0];
        // The name of a bar that runs along the stage is written along it, at its outer side. At the right
        // that is where the names of the bars across the stage are, so those move out of its way.
        $column = $all;
        // Beside the bar, or beside the edge of the stage when that is so near that the letters would stand on it:
        // a truss by a side wall is a hand's width inside of the edge.
        $beside = static function (float $metres) use ($x, $half, $isMeasured): float {
            $edge = $x($metres < 0 ? -$half : $half);
            $gap = $metres < 0 ? $x($metres) - $edge : $edge - $x($metres);

            return $isMeasured && $gap > 0 && $gap < self::BESIDE ? $edge : $x($metres);
        };
        foreach ($lines as [$bar, , , $middle, , $isTurned]) {
            if ($isTurned && abs((int) $bar->turn()) >= self::STEEP) {
                $room['left'] = max($room['left'], $middle[0] < 0 ? self::BESIDE - $beside($middle[0]) : 0.0);
                $column = max($column, $middle[0] < 0 ? 0.0 : $beside($middle[0]) + self::BESIDE);
            }
        }
        $room['right'] = $column - $all;
        /** @var array<string, array{float, float}> $last where the last name of each side is */
        $last = [];
        foreach ($lines as [$bar, $from, $to, $middle, $isKnown, $isTurned]) {
            if ($isTurned) {
                $turn = (int) $bar->turn();
                // Above it for one that only leans. Beside a steep one, away from the middle of the stage.
                $isAbove = abs($turn) < self::STEEP || ($middle[0] < 0) === ($turn > 0);
                $out = abs($turn) < self::STEEP ? 0.0 : abs($beside($middle[0]) - $x($middle[0]));
                $drawn[] = new PlanBar($bar, $x($from[0]), $y($from[1]), $x($to[0]), $y($to[1]), $isKnown, true, false, $x($middle[0]), round($y($middle[1]) + ($isAbove ? -5 - $out : 13 + $out), 1), -$turn);

                continue;
            }
            $isSpot = $from === $to;
            // A spot at the left has its name at its left, so that it isn't written over the stage.
            $side = $isSpot && $from[0] < 0 ? 'left' : 'right';
            // The names of bars stand in one column beside everything, where nothing else is drawn. A spot has its own beside it.
            $at = match (true) {
                'left' === $side => $x($from[0]),
                $isSpot => $x($to[0]),
                default => $column,
            };
            $height = $y($middle[1]);
            $isNamed = !isset($last[$side]) || abs($height - $last[$side][1]) >= self::LINE || abs($at - $last[$side][0]) > 90;
            if ($isNamed) {
                $last[$side] = [$at, $height];
                // As wide as the letters of the plan are, more or less.
                $letters = 8 + 7.2 * mb_strlen($bar->name);
                $room[$side] = max($room[$side], 'left' === $side ? $letters - $at : $at + $letters - $all);
            }
            $drawn[] = new PlanBar($bar, $x($from[0]), $height, $x($to[0]), $height, $isKnown, $isNamed, 'left' === $side, 'left' === $side ? $at - 8 : $at + 8, $height + 4);
        }

        return new self(
            $scale,
            $all,
            round(($back - $front) * $scale, 1),
            $isMeasured ? ['x' => $x(-$half), 'y' => $y((float) $depth), 'width' => round($width * $scale, 1), 'height' => round($depth * $scale, 1)] : null,
            $x(0.0),
            $y(0.0),
            $drawn,
            round($room['right'], 1),
            round($room['left'], 1),
            $isMeasured ? (float) $width : null,
            $isMeasured ? (float) $depth : null,
            $left,
            $back,
        );
    }

    /** Where something that many millimetres to the right of the middle is, from the left. */
    public function x(int $millimetres): float
    {
        return round(($millimetres / 1000 - $this->left) * $this->scale, 1);
    }

    /** Where something that many millimetres behind the front edge is, from the top. */
    public function y(int $millimetres): float
    {
        return round(($this->back - $millimetres / 1000) * $this->scale, 1);
    }
}
