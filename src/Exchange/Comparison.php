<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\EquipmentItem;
use App\Entity\SeatingPlan;
use App\Entity\Space;

/** What a record from a file would change about a venue, and which of their spaces and items are which of ours. */
final class Comparison
{
    /** @var array<string, Change> by key */
    private array $changes = [];

    /** @var array<string, Space> by the id in the file */
    private array $spaces = [];

    /** @var array<string, string> our ids by theirs */
    private array $parts = [];

    /** @var list<EquipmentItem> new ones, which nothing else would save */
    private array $newEquipment = [];

    /** @var list<SeatingPlan> the same */
    private array $newSeating = [];

    public function add(?Change $change): void
    {
        if (null !== $change) {
            $this->changes[$change->key] = $change;
        }
    }

    /** @return array<string, Change> */
    public function changes(): array
    {
        return $this->changes;
    }

    public function isSpace(string $theirs, Space $ours): void
    {
        $this->parts[$theirs] = $ours->getId()->toRfc4122();
        $this->spaces[$theirs] = $ours;
    }

    public function isItem(string $theirs, EquipmentItem $ours, bool $new = false): void
    {
        $this->parts[$theirs] = $ours->getId()->toRfc4122();
        if ($new) {
            $this->newEquipment[] = $ours;
        }
    }

    public function isPlan(string $theirs, SeatingPlan $ours, bool $new = false): void
    {
        $this->parts[$theirs] = $ours->getId()->toRfc4122();
        if ($new) {
            $this->newSeating[] = $ours;
        }
    }

    /** Null also when the space is new and wasn't chosen. */
    public function space(?string $theirs): ?Space
    {
        return null === $theirs ? null : $this->spaces[$theirs] ?? null;
    }

    /** @return array<string, string> */
    public function parts(): array
    {
        return $this->parts;
    }

    /** @return list<EquipmentItem> */
    public function newEquipment(): array
    {
        return $this->newEquipment;
    }

    /** @return list<SeatingPlan> */
    public function newSeating(): array
    {
        return $this->newSeating;
    }

    /** @param ?list<string> $keys all of them when null */
    public function apply(?array $keys = null): void
    {
        // In their own order: a new space has to be there before its equipment.
        foreach ($this->changes as $key => $change) {
            if (null === $keys || \in_array($key, $keys, true)) {
                ($change->apply)();
            }
        }
    }
}
