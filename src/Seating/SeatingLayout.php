<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

use App\Enum\SeatingSide;

/**
 * Where every seat goes on the drawing: the stage at the top, the parts of the auditorium behind each other, and
 * those at the sides turned to the middle. It shows the order of things. It isn't to scale, because nobody measures
 * an auditorium seat by seat.
 */
final readonly class SeatingLayout
{
    /** From the middle of one seat to the next. All of these are what one seat takes in a pretix plan too. */
    public const float SEAT = 25;
    public const float RADIUS = 10;
    private const float ROW = 30;
    private const float CROSS_AISLE = 25;
    private const float MARGIN = 20;
    private const float GAP = 40;
    private const float HEADING = 34;
    private const float STAGE_DEPTH = 60;
    private const float STAGE_LEAST = 240;
    /** About how wide a letter of a section's name is. */
    private const float LETTER = 9;

    /** @param list<PlacedSection> $sections */
    private function __construct(
        public array $sections,
        public float $width,
        public float $height,
        public float $stageX,
        public float $stageY,
        public float $stageWidth,
        public float $stageDepth,
    ) {
    }

    /**
     * @param list<Section> $sections
     *
     * @throws InvalidRows
     */
    public static function of(array $sections): self
    {
        $parts = array_map(self::part(...), $sections);
        $widths = [];
        foreach (SeatingSide::cases() as $side) {
            $widths[$side->value] = max([0, ...array_column(array_filter($parts, static fn (array $part): bool => $part['side'] === $side), 'width')]);
        }
        $centre = max($widths['centre'], self::STAGE_LEAST);
        $left = self::MARGIN + ($widths['left'] > 0 ? $widths['left'] + self::GAP : 0);
        $middles = [
            'left' => self::MARGIN + $widths['left'] / 2,
            'centre' => $left + $centre / 2,
            'right' => $left + $centre + self::GAP + $widths['right'] / 2,
        ];
        $top = self::MARGIN + self::STAGE_DEPTH + self::GAP;
        $foot = array_fill_keys(array_keys($middles), $top);

        $placed = [];
        foreach ($parts as $part) {
            $side = $part['side']->value;
            $x = $middles[$side] - $part['width'] / 2;
            $y = $foot[$side] + self::HEADING;
            $placed[] = new PlacedSection($part['name'], array_map(static fn (PlacedRow $row): PlacedRow => self::move($row, $x, $y), $part['rows']), $middles[$side], $foot[$side] + 16);
            $foot[$side] = $y + $part['height'] + self::GAP;
        }
        $stage = max($widths['centre'] * .7, self::STAGE_LEAST);

        return new self(
            $placed,
            $left + $centre + self::MARGIN + ($widths['right'] > 0 ? self::GAP + $widths['right'] : 0),
            max($foot) - self::GAP + self::MARGIN,
            $middles['centre'] - $stage / 2,
            self::MARGIN,
            $stage,
            self::STAGE_DEPTH,
        );
    }

    public function count(): int
    {
        return array_sum(array_map(static fn (PlacedSection $section): int => $section->count(), $this->sections));
    }

    public function countAccessible(): int
    {
        return array_sum(array_map(static fn (PlacedSection $section): int => $section->countAccessible(), $this->sections));
    }

    public function countRestricted(): int
    {
        return array_sum(array_map(static fn (PlacedSection $section): int => $section->countRestricted(), $this->sections));
    }

    /** @return array{name: string, side: SeatingSide, rows: list<PlacedRow>, width: float, height: float} */
    private static function part(Section $section): array
    {
        $rows = $section->read();
        $across = self::across($rows);
        // One seat more on either side, for the names of the rows.
        $length = (max([0, ...array_map(max(...), $across)]) + 3) * self::SEAT;

        $placed = [];
        $depth = self::RADIUS;
        foreach ($rows as $index => $row) {
            $depth += (0 === $index ? 0 : self::ROW) + ($row->apart ? self::CROSS_AISLE : 0);
            $turn = static fn (float $along): array => match ($section->side) {
                SeatingSide::Centre => ['x' => $along, 'y' => $depth],
                // Turned to the middle, so that the first row is the nearest to it.
                SeatingSide::Left => ['x' => -$depth, 'y' => $along],
                SeatingSide::Right => ['x' => $depth, 'y' => $length - $along],
            };
            $seats = [];
            foreach ($row->seats() as $number => $seat) {
                $at = $turn(($across[$index][$number] + 1.5) * self::SEAT);
                $seats[] = new PlacedSeat($seat, $at['x'], $at['y']);
            }
            if ([] !== $seats) {
                $placed[] = new PlacedRow($row->name, $seats, [
                    $turn((min($across[$index]) + .5) * self::SEAT),
                    $turn((max($across[$index]) + 2.5) * self::SEAT),
                ]);
            }
        }
        $depth += self::RADIUS;
        if (SeatingSide::Left === $section->side) {
            $placed = array_map(static fn (PlacedRow $row): PlacedRow => self::move($row, $depth, 0), $placed);
        }
        [$width, $height] = SeatingSide::Centre === $section->side ? [$length, $depth] : [$depth, $length];

        // A long name over a narrow box needs its room too.
        $wide = max($width, mb_strlen($section->name) * self::LETTER);
        $placed = array_map(static fn (PlacedRow $row): PlacedRow => self::move($row, ($wide - $width) / 2, 0), $placed);

        return ['name' => $section->name, 'side' => $section->side, 'rows' => $placed, 'width' => $wide, 'height' => $height];
    }

    /**
     * How far along its row every seat is, counted in seats. Rows that have the same number of aisles keep them in
     * one line, and what is outside of them begins at the aisle.
     *
     * @param list<Row> $rows
     *
     * @return list<non-empty-list<float>>
     */
    private static function across(array $rows): array
    {
        $columns = [];
        foreach ($rows as $row) {
            foreach ($row->blocks as $index => $block) {
                $columns[\count($row->blocks)][$index] = max($columns[\count($row->blocks)][$index] ?? 0, \count($block));
            }
        }
        $lengths = array_map(static fn (array $widths): int => array_sum($widths) + \count($widths) - 1, $columns);
        $longest = max([0, ...$lengths]);

        $across = [];
        foreach ($rows as $row) {
            $aisles = \count($row->blocks) - 1;
            $start = ($longest - $lengths[$aisles + 1]) / 2;
            $places = [];
            foreach ($row->blocks as $index => $block) {
                $spare = $columns[$aisles + 1][$index] - \count($block);
                $offset = match (true) {
                    0 === $aisles || ($index > 0 && $index < $aisles) => $spare / 2,
                    0 === $index => $spare,
                    default => 0,
                };
                foreach ($block as $number => $seat) {
                    if (null !== $seat) {
                        $places[] = (float) ($start + $offset + $number);
                    }
                }
                $start += $columns[$aisles + 1][$index] + 1;
            }
            $across[] = [] === $places ? [0.0] : $places;
        }

        return $across;
    }

    private static function move(PlacedRow $row, float $x, float $y): PlacedRow
    {
        return new PlacedRow(
            $row->name,
            array_map(static fn (PlacedSeat $placed): PlacedSeat => new PlacedSeat($placed->seat, $placed->x + $x, $placed->y + $y), $row->seats),
            array_map(static fn (array $end): array => ['x' => $end['x'] + $x, 'y' => $end['y'] + $y], $row->ends),
        );
    }
}
