<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

/**
 * Reads rows the way people type them, one line for each row or for several that are alike:
 *
 *     1-10: 1-12 | 13-24          rows 1 to 10, with an aisle in the middle
 *     11: 1-5 _ _ 8-12 | 13-24    two seats are missing
 *
 *     A-F: odd 19-1 | even 2-20   behind a cross-aisle, numbered from the middle
 *
 * Seats go from left to right for somebody who looks at the stage. docs/seating.md describes all of it.
 */
final class RowReader
{
    /** In one part of the auditorium. */
    public const int MOST_SEATS = 10000;
    /** In one row, and rows in one line. */
    private const int MOST_NAMES = 500;

    private const string MISSING = '_';
    private const array PARITY = ['lihi' => 1, 'lihe' => 1, 'liha' => 1, 'odd' => 1, 'sodi' => 0, 'sode' => 0, 'soda' => 0, 'even' => 0];

    /**
     * @return list<Row>
     *
     * @throws InvalidRows
     */
    public static function read(string $text): array
    {
        $rows = [];
        $seen = [];
        $seats = 0;
        $apart = false;
        foreach (self::lines($text) as [$line, $names, $places]) {
            if (null === $places) {
                $apart = [] !== $rows;
                continue;
            }
            $blocks = array_map(static fn (string $block): array => self::names($block, $line), explode('|', $places));
            $numbers = array_filter(array_merge(...$blocks), is_string(...));
            if ([] === $numbers) {
                throw new InvalidRows('seating.no_seats', ['{{ line }}' => $line]);
            }
            $twice = array_diff_key($numbers, array_unique($numbers));
            if ([] !== $twice) {
                throw new InvalidRows('seating.seat_twice', ['{{ line }}' => $line, '{{ seat }}' => array_first($twice)]);
            }
            $blocks = array_map(static fn (array $block): array => array_map(static fn (?string $number): ?Seat => null === $number ? null : new Seat($number), $block), $blocks);
            foreach (self::names($names, $line, false) as $name) {
                if (isset($seen['row '.$name])) {
                    throw new InvalidRows('seating.row_twice', ['{{ line }}' => $line, '{{ row }}' => $name]);
                }
                $seats += \count($numbers);
                if ($seats > self::MOST_SEATS) {
                    throw new InvalidRows('seating.too_many_seats', ['{{ limit }}' => (string) self::MOST_SEATS]);
                }
                $seen['row '.$name] = true;
                $rows[] = new Row($name, $blocks, $apart);
                $apart = false;
            }
        }

        return $rows;
    }

    /**
     * Seats that are something special, typed the same way: "1: 1-4" or "1-10: 1 24".
     *
     * @return list<array{string, string}> rows with a seat each
     *
     * @throws InvalidRows
     */
    public static function readMarks(string $text): array
    {
        $marks = [];
        foreach (self::lines($text) as [$line, $names, $places]) {
            $numbers = array_filter(self::names(str_replace('|', ' ', $places ?? ''), $line), is_string(...));
            foreach (self::names($names, $line, false) as $row) {
                foreach ($numbers as $number) {
                    $marks[] = [$row, $number];
                }
                if (\count($marks) > self::MOST_SEATS) {
                    throw new InvalidRows('seating.too_many_seats', ['{{ limit }}' => (string) self::MOST_SEATS]);
                }
            }
        }

        return $marks;
    }

    /** @return iterable<array{string, string, string|null}> number of the line, names of the rows, and the seats or null for an empty line */
    private static function lines(string $text): iterable
    {
        foreach (preg_split('/\R/u', $text) ?: [] as $index => $line) {
            $number = (string) ($index + 1);
            if ('' === mb_trim($line)) {
                yield [$number, '', null];
                continue;
            }
            $parts = array_map(mb_trim(...), explode(':', $line));
            if (2 !== \count($parts) || '' === $parts[0] || '' === $parts[1]) {
                throw new InvalidRows('seating.no_colon', ['{{ line }}' => $number]);
            }
            yield [$number, $parts[0], $parts[1]];
        }
    }

    /**
     * "1-3 5, 7" as 1, 2, 3, 5, 7.
     *
     * @return ($gaps is true ? list<string|null> : list<string>)
     */
    private static function names(string $text, string $line, bool $gaps = true): array
    {
        $names = [];
        $parity = null;
        $text = (string) preg_replace('/\s*[-–—]\s*/u', '-', $text);
        foreach (preg_split('/[\s,;]+/u', $text, flags: \PREG_SPLIT_NO_EMPTY) ?: [] as $item) {
            $word = self::PARITY[mb_strtolower($item)] ?? null;
            if (null !== $word && null === $parity) {
                $parity = $word;
                continue;
            }
            $more = $gaps && self::MISSING === $item && null === $parity ? [null] : self::range($item, $parity);
            if (null === $more) {
                throw new InvalidRows('seating.not_understood', ['{{ line }}' => $line, '{{ text }}' => mb_substr($item, 0, 40)]);
            }
            $names = [...$names, ...$more];
            $parity = null;
            if (\count($names) > self::MOST_NAMES) {
                throw new InvalidRows('seating.too_long', ['{{ line }}' => $line, '{{ limit }}' => (string) self::MOST_NAMES]);
            }
        }
        if (null !== $parity) {
            throw new InvalidRows('seating.parity_alone', ['{{ line }}' => $line]);
        }

        return $names;
    }

    /** @return list<string>|null */
    private static function range(string $item, ?int $parity): ?array
    {
        if (1 === preg_match('/^(\d{1,4})-(\d{1,4})$/D', $item, $ends)) {
            $numbers = range((int) $ends[1], (int) $ends[2]);

            return array_map(strval(...), array_values(array_filter($numbers, static fn (int $number): bool => null === $parity || $number % 2 === $parity)));
        }
        if (null !== $parity) {
            return null;
        }
        if (1 === preg_match('/^(?:[A-Z]-[A-Z]|[a-z]-[a-z])$/D', $item)) {
            return array_map(chr(...), range(\ord($item[0]), \ord($item[2])));
        }

        return 1 === preg_match('/^[\p{L}\p{N}]{1,10}$/Du', $item) ? [$item] : null;
    }
}
