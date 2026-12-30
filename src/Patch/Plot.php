<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

use App\Entity\Space;
use App\Stage\Bar;
use App\Stage\Plan;

/**
 * Where the heads of a patch are: on the plan of their space, and bar by bar.
 *
 * A venue file says where a head is and what it is on, and nothing about flown and floor. That comes from
 * the kind of the bar, because a boom has a name and stands on the floor. Only a head whose bar the space
 * doesn't know goes by its height, and one without either is shown everywhere.
 */
final readonly class Plot
{
    public const string FLOWN = 'flown';
    public const string FLOOR = 'floor';
    public const string UNKNOWN = 'unknown';

    /** Pixels around a mark in which another one leaves no room for an address. */
    private const float ROOM = 34.0;

    /**
     * @param list<PlotMark>  $marks
     * @param list<PlotGroup> $groups
     */
    private function __construct(
        /** Null when no head says where it is: then there are only the lists by bar. */
        public ?Plan $plan,
        public array $marks,
        public array $groups,
        /** How many heads name a bar and don't say where on it they are. */
        public int $unplaced,
        public bool $hasFlown,
        public bool $hasFloor,
    ) {
    }

    /** Null for a patch in which no head has a place or a bar. */
    public static function of(VenueFile $content, Space $space): ?self
    {
        $heads = array_values(array_filter($content->heads ?? [], static fn (PatchHead $head): bool => $head->hasPlace() || null !== $head->bar));
        if ([] === $heads) {
            return null;
        }
        $bars = [];
        foreach ($space->getBars() as $bar) {
            $bars[Bar::key($bar->name)] = $bar;
        }
        $sheetOf = static function (PatchHead $head) use ($bars): string {
            $bar = null === $head->bar ? null : $bars[Bar::key($head->bar)] ?? null;

            return match (true) {
                null !== $bar => $bar->kind->isFlown() ? self::FLOWN : self::FLOOR,
                null !== $head->z => $head->z > 0 ? self::FLOWN : self::FLOOR,
                default => self::UNKNOWN,
            };
        };
        $placed = array_values(array_filter($heads, static fn (PatchHead $head): bool => $head->hasPlace()));
        // The stage as it was when this version was made, and otherwise as the space has it now.
        $width = null !== $content->stage ? $content->stage['width'] / 1000 : (null === $space->getStageWidth() ? null : (float) $space->getStageWidth());
        $depth = null !== $content->stage ? $content->stage['depth'] / 1000 : (null === $space->getStageDepth() ? null : (float) $space->getStageDepth());
        $plan = [] === $placed ? null : Plan::of($width, $depth, array_values($bars), array_map(static fn (PatchHead $head): array => [(int) $head->x, (int) $head->y], $placed), 760, 620);

        $sheets = array_map($sheetOf, $heads);

        return new self(
            $plan,
            null === $plan ? [] : self::marks($plan, $placed, $sheetOf),
            self::groups($heads, $bars, $sheetOf),
            \count($heads) - \count($placed),
            \in_array(self::FLOWN, $sheets, true),
            \in_array(self::FLOOR, $sheets, true),
        );
    }

    /**
     * @param list<PatchHead>             $placed
     * @param \Closure(PatchHead): string $sheetOf
     *
     * @return list<PlotMark>
     */
    private static function marks(Plan $plan, array $placed, \Closure $sheetOf): array
    {
        $spots = [];
        foreach ($placed as $head) {
            $spots[$head->x.' '.$head->y.' '.$sheetOf($head)][] = $head;
        }
        // Which marks are near which, without comparing every one with every other.
        $cells = [];
        $at = [];
        foreach ($spots as $key => $here) {
            $at[$key] = [$plan->x((int) $here[0]->x), $plan->y((int) $here[0]->y)];
            $cells[(int) floor($at[$key][0] / self::ROOM)][(int) floor($at[$key][1] / self::ROOM)][] = $key;
        }
        $marks = [];
        foreach ($spots as $key => $here) {
            [$x, $y] = $at[$key];
            usort($here, static fn (PatchHead $a, PatchHead $b): int => [null === $a->number, $a->number, $a->position] <=> [null === $b->number, $b->number, $b->position]);
            $numbers = array_map(static fn (PatchHead $head): string => null === $head->number ? '·' : (string) $head->number, $here);
            $label = implode(' ', \array_slice($numbers, 0, 3)).(\count($numbers) > 3 ? ' +'.(\count($numbers) - 3) : '');
            $isAlone = true;
            for ($column = (int) floor($x / self::ROOM) - 1; $isAlone && $column <= (int) floor($x / self::ROOM) + 1; ++$column) {
                for ($row = (int) floor($y / self::ROOM) - 1; $row <= (int) floor($y / self::ROOM) + 1; ++$row) {
                    foreach ($cells[$column][$row] ?? [] as $other) {
                        if ($other !== $key && abs($at[$other][0] - $x) < self::ROOM && abs($at[$other][1] - $y) < self::ROOM) {
                            $isAlone = false;
                            break 2;
                        }
                    }
                }
            }
            $only = 1 === \count($here) && $here[0]->isPatched() ? $here[0] : null;
            $marks[] = new PlotMark($x, $y, $here, $sheetOf($here[0]), $label, $isAlone && null !== $only ? $only->universe.'.'.$only->address : null);
        }

        return $marks;
    }

    /**
     * @param list<PatchHead>             $heads
     * @param array<string, Bar>          $bars    of the space, by Bar::key, from the audience to the back wall
     * @param \Closure(PatchHead): string $sheetOf
     *
     * @return list<PlotGroup>
     */
    private static function groups(array $heads, array $bars, \Closure $sheetOf): array
    {
        $on = [];
        foreach ($heads as $head) {
            $on[null === $head->bar ? '' : Bar::key($head->bar)][] = $head;
        }
        // The bars of the space in their order, then the ones only the patch knows, then what is on no bar.
        $known = array_intersect_key($bars, $on);
        $others = array_diff_key($on, $bars, ['' => true]);
        ksort($others, \SORT_NATURAL);
        $groups = [];
        foreach ([...array_keys($known), ...array_keys($others), ...(isset($on['']) ? [''] : [])] as $key) {
            $key = (string) $key;
            $here = $on[$key];
            usort($here, static fn (PatchHead $a, PatchHead $b): int => [null === $a->x, $a->x, null === $a->number, $a->number, $a->position] <=> [null === $b->x, $b->x, null === $b->number, $b->number, $b->position]);
            $bar = $bars[$key] ?? null;
            $groups[] = new PlotGroup('' === $key ? null : $bar->name ?? $here[0]->bar, $bar, $here, self::theOne(array_map($sheetOf, $here)));
        }

        return $groups;
    }

    /**
     * @param non-empty-list<string> $sheets
     *
     * @return string the sheet that all of them are on, or Plot::UNKNOWN for a group that is on several
     */
    private static function theOne(array $sheets): string
    {
        return 1 === \count(array_unique($sheets)) ? $sheets[0] : self::UNKNOWN;
    }
}
