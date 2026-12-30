<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

use App\Stage\Length;

/**
 * Says what differs between the heads of two versions of a patch.
 *
 * The file has no lasting name for a head, so the same one is looked for three times: by its number on the
 * console, then by its name, then by where it is addressed. Each time only what is there once on both sides
 * counts, so four heads called "Par" are never mixed up by their name. What is left over is new or gone.
 */
final readonly class PatchComparer
{
    /**
     * @param list<PatchHead> $older
     * @param list<PatchHead> $newer
     *
     * @return list<HeadDifference> in the order of the newer version, and then what is gone
     */
    public function compare(array $older, array $newer): array
    {
        /** @var array<int, PatchHead> $was the older head of each newer one, by its place in the list */
        $was = [];
        $waiting = $older;
        $open = $newer;
        $ways = [
            static fn (PatchHead $head): ?string => null === $head->number ? null : (string) $head->number,
            static fn (PatchHead $head): string => mb_strtolower($head->name),
            static fn (PatchHead $head): ?string => $head->isPatched() ? $head->universe.'.'.$head->address : null,
        ];
        foreach ($ways as $way) {
            $before = self::once($waiting, $way);
            foreach (self::once($open, $way) as $key => $index) {
                if (isset($before[$key])) {
                    $was[$index] = $waiting[$before[$key]];
                    unset($waiting[$before[$key]], $open[$index]);
                }
            }
        }

        $differences = [];
        foreach ($newer as $index => $head) {
            if (!isset($was[$index])) {
                $differences[] = new HeadDifference($head, HeadDifference::ADDED);
                continue;
            }
            $facts = [];
            $then = self::facts($was[$index]);
            foreach (self::facts($head) as $key => $now) {
                if ($then[$key] !== $now) {
                    $facts[$key] = ['before' => $then[$key], 'after' => $now];
                }
            }
            if ([] !== $facts) {
                $differences[] = new HeadDifference($head, HeadDifference::CHANGED, $facts);
            }
        }
        foreach ($waiting as $head) {
            $differences[] = new HeadDifference($head, HeadDifference::GONE);
        }

        return $differences;
    }

    /**
     * @param array<int, PatchHead>        $heads
     * @param \Closure(PatchHead): ?string $way
     *
     * @return array<string, int> where each head is, for those that no other shares this with
     */
    private static function once(array $heads, \Closure $way): array
    {
        $found = [];
        $twice = [];
        foreach ($heads as $index => $head) {
            $key = $way($head);
            if (null === $key) {
                continue;
            }
            // With a letter in front, or PHP would turn "7" into a number.
            $key = 'k'.$key;
            isset($found[$key]) ? $twice[$key] = true : $found[$key] = $index;
        }

        return array_diff_key($found, $twice);
    }

    /** @return array<string, string> by a translation key */
    private static function facts(PatchHead $head): array
    {
        return [
            'patch.head_number' => (string) $head->number,
            'patch.head_name' => $head->name,
            'patch.head_type' => implode(', ', array_filter([$head->type, $head->mode], static fn (?string $part): bool => null !== $part && '' !== $part)),
            'patch.head_place' => $head->isPatched() ? $head->universe.'.'.$head->address : '',
            'patch.head_channels' => (string) $head->channels,
            'plot.bar' => $head->bar ?? '',
            'plot.from_centre' => null === $head->x ? '' : Length::metres($head->x),
            'plot.from_edge' => null === $head->y ? '' : Length::metres($head->y),
            'plot.height' => null === $head->z ? '' : Length::metres($head->z),
        ];
    }
}
