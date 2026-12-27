<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\SeatingSide;
use App\Seating\InvalidRows;
use App\Seating\PlacedRow;
use App\Seating\PlacedSeat;
use App\Seating\Row;
use App\Seating\RowReader;
use App\Seating\Seat;
use App\Seating\SeatingLayout;
use App\Seating\Section;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What people type as rows, and where their seats go. */
final class RowReaderTest extends TestCase
{
    /** @return iterable<string, array{string, list<string>}> */
    public static function rows(): iterable
    {
        yield 'one row' => ['1: 1-3', ['1: 1 2 3']];
        yield 'several alike' => ['1-3: 1-2', ['1: 1 2', '2: 1 2', '3: 1 2']];
        yield 'an aisle' => ['1: 1-2 | 3-4', ['1: 1 2 | 3 4']];
        yield 'from right to left' => ['1: 3-1', ['1: 3 2 1']];
        yield 'numbered from the middle' => ['1: lihi 5-1 | sodi 2-6', ['1: 5 3 1 | 2 4 6']];
        yield 'the same in English, and ends that don\'t fit' => ['1: ODD 6-1 | even 1-6', ['1: 5 3 1 | 2 4 6']];
        yield 'missing seats' => ['1: 1 _ _ 4', ['1: 1 _ _ 4']];
        yield 'letters' => ['A-C: a-c', ['A: a b c', 'B: a b c', 'C: a b c']];
        yield 'names of their own' => ['Č, 12a: 1 1B 2', ['Č: 1 1B 2', '12a: 1 1B 2']];
        yield 'spaces, commas and other dashes' => ["  1 – 2 :1 — 3,5;7  \r\n", ['1: 1 2 3 5 7', '2: 1 2 3 5 7']];
        yield 'a cross-aisle' => ["\n1: 1\n\n\n2-3: 1\n\n", ['1: 1', '/ 2: 1', '3: 1']];
        yield 'nothing' => [" \n ", []];
        yield 'names that look like the same number' => ['1, 01: 1 01', ['1: 1 01', '01: 1 01']];
    }

    /** @param list<string> $expected */
    #[DataProvider('rows')]
    public function testItUnderstands(string $text, array $expected): void
    {
        self::assertSame($expected, array_map(static fn (Row $row): string => ($row->apart ? '/ ' : '').$row->name.': '.implode(' | ', array_map(
            static fn (array $block): string => implode(' ', array_map(static fn (?Seat $seat): string => $seat->number ?? '_', $block)),
            $row->blocks,
        )), RowReader::read($text)));
    }

    /** @return iterable<string, array{string, string, array<string, string>}> */
    public static function mistakes(): iterable
    {
        yield 'no colon' => ["1: 1-5\n2 1-5", 'seating.no_colon', ['{{ line }}' => '2']];
        yield 'two colons' => ['1: 1: 2', 'seating.no_colon', ['{{ line }}' => '1']];
        yield 'no row' => [': 1-5', 'seating.no_colon', ['{{ line }}' => '1']];
        yield 'no seats' => ['1: _ | _', 'seating.no_seats', ['{{ line }}' => '1']];
        yield 'an unknown sign' => ['1: 1-5 *', 'seating.not_understood', ['{{ line }}' => '1', '{{ text }}' => '*']];
        yield 'half a range' => ['1: 1-', 'seating.not_understood', ['{{ line }}' => '1', '{{ text }}' => '1-']];
        yield 'letters and numbers' => ['1: A-5', 'seating.not_understood', ['{{ line }}' => '1', '{{ text }}' => 'A-5']];
        yield 'odd without numbers' => ['1: 1-5 lihi', 'seating.parity_alone', ['{{ line }}' => '1']];
        yield 'odd before one seat' => ['1: lihi A', 'seating.not_understood', ['{{ line }}' => '1', '{{ text }}' => 'A']];
        yield 'a missing row' => ['_: 1-5', 'seating.not_understood', ['{{ line }}' => '1', '{{ text }}' => '_']];
        yield 'a seat twice' => ['1: 1-5 | 5-9', 'seating.seat_twice', ['{{ line }}' => '1', '{{ seat }}' => '5']];
        yield 'a row twice' => ["1-3: 1-5\n3: 1-5", 'seating.row_twice', ['{{ line }}' => '2', '{{ row }}' => '3']];
        yield 'a very long row' => ['1: 1-9999', 'seating.too_long', ['{{ line }}' => '1', '{{ limit }}' => '500']];
        yield 'too many of them' => ['1-400: 1-400', 'seating.too_many_seats', ['{{ limit }}' => '10000']];
    }

    /** @param array<string, string> $parameters */
    #[DataProvider('mistakes')]
    public function testItSaysWhatIsWrong(string $text, string $reason, array $parameters): void
    {
        try {
            RowReader::read($text);
        } catch (InvalidRows $problem) {
            self::assertSame([$reason, $parameters], [$problem->reason, $problem->parameters]);

            return;
        }
        self::fail('It should not be understood.');
    }

    public function testMarksHaveToFitTheRows(): void
    {
        $section = self::section('1-3: 1-4', accessible: '1: 1 4', restricted: "1-3: 4\n2: 1");
        self::assertSame(
            ['1: 1a 2 3 4ar', '2: 1r 2 3 4r', '3: 1 2 3 4r'],
            array_map(static fn (Row $row): string => $row->name.': '.implode(' ', array_map(static fn (Seat $seat): string => $seat->number.($seat->accessible ? 'a' : '').($seat->restricted ? 'r' : ''), $row->seats())), $section->read()),
        );

        try {
            self::section('1-3: 1-4', restricted: '4: 1')->read();
            self::fail('There is no fourth row.');
        } catch (InvalidRows $problem) {
            self::assertSame(['seating.no_such_seat', 'restricted', ['{{ row }}' => '4', '{{ seat }}' => '1']], [$problem->reason, $problem->field, $problem->parameters]);
        }
    }

    public function testAnAisleStaysInOneLine(): void
    {
        [$first, $second, $third] = SeatingLayout::of([self::section("1: 1-2 | 3-4\n2: 1-3 | 4-8\n3: 1-4")])->sections[0]->rows;

        // Seats at the aisle are one above the other, although the second row is longer on both sides.
        self::assertSame(self::at($first, '2')->x, self::at($second, '3')->x);
        self::assertSame(self::at($first, '3')->x, self::at($second, '4')->x);
        self::assertSame(2 * SeatingLayout::SEAT, self::at($first, '3')->x - self::at($first, '2')->x);
        // A row without an aisle is in the middle of the whole.
        self::assertSame(self::at($second, '1')->x + self::at($second, '8')->x, self::at($third, '1')->x + self::at($third, '4')->x);
    }

    public function testSidesAreTurnedToTheMiddle(): void
    {
        $layout = SeatingLayout::of([
            self::section('1-2: 1-6'),
            self::section('1-2: 1-6', SeatingSide::Left),
            self::section('1-2: 1-6', SeatingSide::Right),
            self::section('1: 1-6'),
        ]);
        [$stalls, $left, $right, $balcony] = $layout->sections;

        // From left to right for whoever sits there: on the left side that is away from the stage, on the right side towards it.
        self::assertLessThan(self::at($left->rows[0], '6')->y, self::at($left->rows[0], '1')->y);
        self::assertGreaterThan(self::at($right->rows[0], '6')->y, self::at($right->rows[0], '1')->y);
        // The first row is the nearest to the middle.
        self::assertLessThan(self::at($left->rows[0], '1')->x, self::at($left->rows[1], '1')->x);
        self::assertGreaterThan(self::at($right->rows[0], '1')->x, self::at($right->rows[1], '1')->x);
        self::assertLessThan(self::at($stalls->rows[0], '1')->x, self::at($left->rows[0], '1')->x);
        self::assertGreaterThan(self::at($stalls->rows[1], '1')->y, self::at($balcony->rows[0], '1')->y);
        self::assertSame(42, $layout->count());
        self::assertInside($layout);
    }

    public function testNothingOverlapsAndEverythingIsInside(): void
    {
        $layout = SeatingLayout::of([
            self::section("1-3: lihi 21-1 | sodi 2-22\n4-9: 1-9 | 10-13 _ _ 16-17 | 18-22\n\n10: 1-40"),
            self::section('A: 1', SeatingSide::Left, name: 'Loža z zelo dolgim imenom'),
            self::section('A-D: 1-12', SeatingSide::Right),
            self::section('B: 1-3', SeatingSide::Left),
        ]);
        self::assertInside($layout);

        $places = [];
        foreach ($layout->sections as $section) {
            foreach ($section->rows as $row) {
                foreach ($row->seats as $seat) {
                    foreach ($places as $other) {
                        self::assertGreaterThanOrEqual(2 * SeatingLayout::RADIUS, hypot($seat->x - $other->x, $seat->y - $other->y));
                    }
                    $places[] = $seat;
                }
            }
        }
        self::assertCount($layout->count(), $places);
    }

    private static function section(string $rows, SeatingSide $side = SeatingSide::Centre, string $accessible = '', string $restricted = '', string $name = 'Parter'): Section
    {
        return Section::fromArray(['name' => $name, 'side' => $side->value, 'rows' => $rows, 'accessible' => $accessible, 'restricted' => $restricted]);
    }

    private static function at(PlacedRow $row, string $number): PlacedSeat
    {
        return array_find($row->seats, static fn (PlacedSeat $placed): bool => $placed->seat->number === $number) ?? self::fail('There is no seat '.$number.'.');
    }

    private static function assertInside(SeatingLayout $layout): void
    {
        foreach ($layout->sections as $section) {
            foreach ($section->rows as $row) {
                foreach ([...array_map(static fn (PlacedSeat $seat): array => ['x' => $seat->x, 'y' => $seat->y], $row->seats), ...$row->ends] as $place) {
                    self::assertGreaterThan(SeatingLayout::RADIUS, $place['x']);
                    self::assertGreaterThan($layout->stageY + $layout->stageDepth, $place['y']);
                    self::assertLessThan($layout->width - SeatingLayout::RADIUS, $place['x']);
                    self::assertLessThan($layout->height - SeatingLayout::RADIUS, $place['y']);
                }
            }
        }
    }
}
