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
            $middle = ($bar->offset ?? 0) / 1000;
            $isSpot = $bar->kind->isSpot() || (null === $bar->length && !$bar->kind->isFlown());
            $reach = match (true) {
                $isSpot => 0.0,
                null !== $bar->length => $bar->length / 2000,
                $isMeasured => $half,
                default => self::NOMINAL / 2,
            };
            $lines[] = [$bar, $middle - $reach, $middle + $reach, $bar->distance / 1000, $isSpot || null !== $bar->length];
            $grow($middle - $reach, $bar->distance / 1000);
            $grow($middle + $reach, $bar->distance / 1000);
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

        usort($lines, static fn (array $a, array $b): int => [$b[3], $a[2]] <=> [$a[3], $b[2]]);
        $drawn = [];
        $all = round(($right - $left) * $scale, 1);
        $room = ['left' => 0.0, 'right' => 0.0];
        /** @var array<string, array{float, float}> $last where the last name of each side is */
        $last = [];
        foreach ($lines as [$bar, $from, $to, $distance, $isKnown]) {
            // A spot at the left has its name at its left, so that it isn't written over the stage.
            $side = $from === $to && $from < 0 ? 'left' : 'right';
            // The names of bars stand in one column beside everything, where nothing else is drawn. A spot has its own beside it.
            $at = match (true) {
                'left' === $side => $x($from),
                $from === $to => $x($to),
                default => $all,
            };
            $isNamed = !isset($last[$side]) || abs($y($distance) - $last[$side][1]) >= self::LINE || abs($at - $last[$side][0]) > 90;
            if ($isNamed) {
                $last[$side] = [$at, $y($distance)];
                // As wide as the letters of the plan are, more or less.
                $letters = 8 + 7.2 * mb_strlen($bar->name);
                $room[$side] = max($room[$side], 'left' === $side ? $letters - $at : $at + $letters - $all);
            }
            $drawn[] = new PlanBar($bar, $x($from), $x($to), $y($distance), $isKnown, $isNamed, 'left' === $side, 'left' === $side ? $at - 8 : $at + 8);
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
