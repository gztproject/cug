<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

/** Finds what changed between two versions of a show. A cue keeps its id, also when it is renamed or moved. */
final readonly class ShowComparer
{
    public function __construct(private CuePresenter $presenter)
    {
    }

    /** @return list<CueDifference> in the order of the newer version, and then what is gone */
    public function compare(ShowFile $older, ShowFile $newer): array
    {
        $before = [];
        foreach ($older->cues as $cue) {
            $before[$cue->id] ??= $cue;
        }
        $kept = [];
        $places = [];
        foreach ($newer->cues as $cue) {
            if (isset($before[$cue->id]) && !isset($kept[$cue->id])) {
                $kept[$cue->id] = true;
                $places[$cue->id] = $before[$cue->id]->position;
            }
        }
        $still = $this->inOrder($places);
        $differences = [];
        $seen = [];
        foreach ($newer->cues as $cue) {
            $old = isset($seen[$cue->id]) ? null : $before[$cue->id] ?? null;
            $seen[$cue->id] = true;
            if (null === $old) {
                $differences[] = new CueDifference($cue, 'new');
                continue;
            }
            $facts = [];
            $was = $this->all($old, $older);
            $is = $this->all($cue, $newer);
            foreach (array_keys($was + $is) as $key) {
                if (($was[$key] ?? '') !== ($is[$key] ?? '')) {
                    $facts[$key] = ['before' => $was[$key] ?? '', 'after' => $is[$key] ?? ''];
                }
            }
            if (!isset($still[$cue->id])) {
                $differences[] = new CueDifference($cue, 'moved', ['cue.position' => ['before' => (string) $old->position, 'after' => (string) $cue->position], ...$facts]);
            } elseif ([] !== $facts) {
                $differences[] = new CueDifference($cue, 'changed', $facts);
            }
        }
        foreach ($older->cues as $cue) {
            if (!isset($seen[$cue->id])) {
                $differences[] = new CueDifference($cue, 'gone');
            }
        }

        return $differences;
    }

    /** @return array<string, string> */
    private function all(Cue $cue, ShowFile $show): array
    {
        return ['cue.name' => $cue->name, 'cue.text' => $cue->text, 'cue.colour' => $cue->colour ?? '', ...$this->presenter->facts($cue, $show, numbered: false)];
    }

    /**
     * The longest run of cues that are still in the same order. Whoever isn't in it was moved, so
     * one cue that goes from the end to the beginning is one change and not a change of all.
     *
     * @param array<string, int> $places where each was before, in the order of now
     *
     * @return array<string, true>
     */
    private function inOrder(array $places): array
    {
        $ids = array_map(strval(...), array_keys($places));
        $values = array_values($places);
        $ends = [];
        $previous = [];
        foreach ($values as $index => $value) {
            $low = 0;
            $high = \count($ends);
            while ($low < $high) {
                $middle = intdiv($low + $high, 2);
                if ($values[$ends[$middle]] < $value) {
                    $low = $middle + 1;
                } else {
                    $high = $middle;
                }
            }
            $previous[$index] = $low > 0 ? $ends[$low - 1] : null;
            $ends[$low] = $index;
        }
        $run = [];
        for ($index = [] === $ends ? null : $ends[\count($ends) - 1]; null !== $index; $index = $previous[$index]) {
            $run[$ids[$index]] = true;
        }

        return $run;
    }
}
