<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

/** What App\Rig\RigReader found in an MVR file. For display only: the file itself is what is kept. */
final readonly class Rig
{
    public function __construct(
        public string $version,
        /** The program that saved it. Many don't say. */
        public string $provider,
        /** @var list<RigFixture> */
        public array $fixtures,
        /** @var list<RigShape> */
        public array $shapes,
        /** How many things have no box, because their model is missing or can't be read. */
        public int $withoutBox,
    ) {
    }

    /** @return list<int> */
    public function universes(): array
    {
        $universes = [];
        foreach ($this->fixtures as $fixture) {
            foreach ($fixture->addresses as [$universe]) {
                $universes[$universe] = true;
            }
        }
        ksort($universes);

        return array_keys($universes);
    }

    /** @return list<RigFixture> by number, and by address where there is none */
    public function inOrder(): array
    {
        $fixtures = $this->fixtures;
        usort($fixtures, static fn (RigFixture $a, RigFixture $b): int => ['' === $a->id ? 1 : 0, 0] <=> ['' === $b->id ? 1 : 0, 0] ?: strnatcmp($a->id, $b->id) ?: ($a->addresses[0] ?? [\PHP_INT_MAX, 0]) <=> ($b->addresses[0] ?? [\PHP_INT_MAX, 0]) ?: $a->position <=> $b->position);

        return $fixtures;
    }

    /**
     * Only numbers, for assets/controllers/rig_controller.js. The rest it finds in the table.
     *
     * @return array{layers: list<string>, fixtures: list<list<int|float|string>>, shapes: list<list<int>>}
     */
    public function forViewer(): array
    {
        $layers = array_values(array_unique([...array_map(static fn (RigFixture $fixture): string => $fixture->layer, $this->fixtures), ...array_map(static fn (RigShape $shape): string => $shape->layer, $this->shapes)]));
        $number = array_flip($layers);

        return [
            'layers' => $layers,
            'fixtures' => array_map(static fn (RigFixture $fixture): array => [$fixture->position, $number[$fixture->layer], ...$fixture->at, ...$fixture->beam, $fixture->id], $this->fixtures),
            'shapes' => array_map(static fn (RigShape $shape): array => [$number[$shape->layer], 'truss' === $shape->kind ? 1 : 0, ...array_merge(...$shape->corners)], $this->shapes),
        ];
    }

    /** @return array<string, int> how many there are of each type, most first */
    public function types(): array
    {
        $types = array_count_values(array_map(static fn (RigFixture $fixture): string => $fixture->typeName() ?: $fixture->name, $this->fixtures));
        arsort($types);

        return $types;
    }
}
