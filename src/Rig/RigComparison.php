<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

use App\Patch\PatchHead;

/**
 * Whether a drawing and a patch agree. The address decides which light is which, because the light
 * only answers there. What is left is found by its number, and then its address differs.
 */
final readonly class RigComparison
{
    private function __construct(
        /** How many are the same in both. */
        public int $same,
        /** @var list<RigDifference> */
        public array $differences,
    ) {
    }

    /** @param list<PatchHead> $heads */
    public static function of(Rig $rig, array $heads): self
    {
        $byAddress = [];
        $byNumber = [];
        foreach ($heads as $index => $head) {
            if ($head->isPatched()) {
                $byAddress[$head->universe.'.'.$head->address][] = $index;
            }
            if (null !== $head->number) {
                $byNumber[(string) $head->number][] = $index;
            }
        }
        $found = [];
        $taken = [];
        // Lights that share an address go to the head with the same number first.
        foreach ([true, false] as $sameNumber) {
            foreach ($rig->fixtures as $place => $fixture) {
                foreach (isset($found[$place]) ? [] : $fixture->addresses as [$universe, $address]) {
                    foreach ($byAddress[$universe.'.'.$address] ?? [] as $index) {
                        if (!isset($taken[$index]) && (!$sameNumber || (string) $heads[$index]->number === $fixture->id)) {
                            $found[$place] = $index;
                            $taken[$index] = true;
                            break 2;
                        }
                    }
                }
            }
        }
        $same = 0;
        $differences = [];
        foreach ($rig->fixtures as $place => $fixture) {
            $index = $found[$place] ?? null;
            if (null !== $index) {
                $number = $heads[$index]->number;
                if (null === $number || '' === $fixture->id || (string) $number === $fixture->id) {
                    ++$same;
                } else {
                    $differences[] = new RigDifference($fixture, $heads[$index]);
                }
                continue;
            }
            $index = array_find('' === $fixture->id ? [] : $byNumber[$fixture->id] ?? [], static fn (int $index): bool => !isset($taken[$index]));
            if (null !== $index) {
                $taken[$index] = true;
            }
            $differences[] = new RigDifference($fixture, null === $index ? null : $heads[$index]);
        }
        foreach ($heads as $index => $head) {
            if (!isset($taken[$index])) {
                $differences[] = new RigDifference(null, $head);
            }
        }

        return new self($same, $differences);
    }
}
