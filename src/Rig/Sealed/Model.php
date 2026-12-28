<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig\Sealed;

/**
 * Finds out how large a model is. Its surfaces are never read: a box is enough to show where a
 * truss or a platform is, and models may have rights of their own.
 */
final class Model
{
    private const int MAX_NODES = 20_000;

    /** @var array{float, float, float} */
    private array $low = [\INF, \INF, \INF];
    /** @var array{float, float, float} */
    private array $high = [-\INF, -\INF, -\INF];
    private int $visited = 0;

    /** @return ?array{float, float, float, float, float, float} the smallest x, y and z and then the largest, in millimetres with the height last */
    public static function boxOf(string $bytes): ?array
    {
        $model = new self();
        if (str_starts_with($bytes, 'glTF')) {
            $length = unpack('V', $bytes, 12);
            $model->readGltf(substr($bytes, 20, \is_array($length) && \is_int($length[1]) ? $length[1] : 0));
        } elseif (str_starts_with($bytes, 'MM')) {
            $model->read3ds($bytes, 0, \strlen($bytes), 0);
        } else {
            $model->readGltf($bytes);
        }

        $box = [...$model->low, ...$model->high];

        return [] === array_filter($box, static fn (float $value): bool => !is_finite($value)) ? $box : null;
    }

    /** How many bytes of a GLB have to be there: the description comes first, and the surfaces after it. */
    public static function descriptionLength(string $start): int
    {
        $length = str_starts_with($start, 'glTF') && \strlen($start) >= 20 ? unpack('V', $start, 12) : false;

        return \is_array($length) && \is_int($length[1]) ? 20 + $length[1] : \PHP_INT_MAX;
    }

    /** glTF is in metres and has the height in the middle. The file says the limits of every surface. */
    private function readGltf(string $json): void
    {
        $file = json_decode($json, true, 64);
        if (!\is_array($file) || !\is_array($file['nodes'] ?? null) || !\is_array($file['meshes'] ?? null)) {
            return;
        }
        $children = [];
        foreach ($file['nodes'] as $node) {
            foreach (\is_array($node) && \is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
                $children[\is_int($child) ? $child : -1] = true;
            }
        }
        foreach (array_keys($file['nodes']) as $number) {
            if (!isset($children[$number])) {
                $this->node($file, $number, [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1], 0);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $file
     * @param list<float|int>         $parent a glTF matrix, column by column
     */
    private function node(array $file, mixed $number, array $parent, int $depth): void
    {
        $node = \is_array($file['nodes'] ?? null) && \is_int($number) ? $file['nodes'][$number] ?? null : null;
        if (!\is_array($node) || $depth > 32 || ++$this->visited > self::MAX_NODES) {
            return;
        }
        $matrix = self::multiply($parent, self::matrixOf($node));
        $mesh = \is_array($file['meshes'] ?? null) && \is_int($node['mesh'] ?? null) ? $file['meshes'][$node['mesh']] ?? null : null;
        foreach (\is_array($mesh) && \is_array($mesh['primitives'] ?? null) ? $mesh['primitives'] : [] as $primitive) {
            $position = \is_array($primitive) && \is_array($primitive['attributes'] ?? null) ? $primitive['attributes']['POSITION'] ?? null : null;
            $accessor = \is_array($file['accessors'] ?? null) && \is_int($position) ? $file['accessors'][$position] ?? null : null;
            $low = \is_array($accessor) ? self::numbers($accessor['min'] ?? null, 3) : null;
            $high = \is_array($accessor) ? self::numbers($accessor['max'] ?? null, 3) : null;
            if (null === $low || null === $high || ++$this->visited > self::MAX_NODES) {
                continue;
            }
            foreach ([$low[0], $high[0]] as $x) {
                foreach ([$low[1], $high[1]] as $y) {
                    foreach ([$low[2], $high[2]] as $z) {
                        $at = [];
                        for ($row = 0; $row < 3; ++$row) {
                            $at[] = 1000 * ($matrix[$row] * $x + $matrix[4 + $row] * $y + $matrix[8 + $row] * $z + $matrix[12 + $row]);
                        }
                        $this->add($at[0], -$at[2], $at[1]);
                    }
                }
            }
        }
        foreach (\is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
            $this->node($file, $child, $matrix, $depth + 1);
        }
    }

    /**
     * @param array<array-key, mixed> $node
     *
     * @return list<float|int>
     */
    private static function matrixOf(array $node): array
    {
        $matrix = self::numbers($node['matrix'] ?? null, 16);
        if (null !== $matrix) {
            return $matrix;
        }
        [$x, $y, $z, $w] = self::numbers($node['rotation'] ?? null, 4) ?? [0, 0, 0, 1];
        [$sx, $sy, $sz] = self::numbers($node['scale'] ?? null, 3) ?? [1, 1, 1];
        [$tx, $ty, $tz] = self::numbers($node['translation'] ?? null, 3) ?? [0, 0, 0];

        return [
            $sx * (1 - 2 * ($y * $y + $z * $z)), $sx * 2 * ($x * $y + $z * $w), $sx * 2 * ($x * $z - $y * $w), 0,
            $sy * 2 * ($x * $y - $z * $w), $sy * (1 - 2 * ($x * $x + $z * $z)), $sy * 2 * ($y * $z + $x * $w), 0,
            $sz * 2 * ($x * $z + $y * $w), $sz * 2 * ($y * $z - $x * $w), $sz * (1 - 2 * ($x * $x + $y * $y)), 0,
            $tx, $ty, $tz, 1,
        ];
    }

    /**
     * @param list<float|int> $a
     * @param list<float|int> $b
     *
     * @return list<float|int>
     */
    private static function multiply(array $a, array $b): array
    {
        $product = [];
        for ($column = 0; $column < 4; ++$column) {
            for ($row = 0; $row < 4; ++$row) {
                $sum = 0;
                for ($step = 0; $step < 4; ++$step) {
                    $sum += $a[4 * $step + $row] * $b[4 * $column + $step];
                }
                $product[] = $sum;
            }
        }

        return $product;
    }

    /** @return ?list<float|int> */
    private static function numbers(mixed $values, int $count): ?array
    {
        if (!\is_array($values) || !array_is_list($values) || \count($values) !== $count) {
            return null;
        }
        $numbers = [];
        foreach ($values as $value) {
            if ((!\is_int($value) && !\is_float($value)) || !is_finite((float) $value)) {
                return null;
            }
            $numbers[] = $value;
        }

        return $numbers;
    }

    /** 3DS is in millimetres and has the height last. It is made of blocks within blocks; only the corners matter. */
    private function read3ds(string $bytes, int $from, int $to, int $depth): void
    {
        for ($at = $from; $at + 6 <= $to && ++$this->visited < self::MAX_NODES;) {
            $block = unpack('vid/Vlength', $bytes, $at);
            if (!\is_array($block) || !\is_int($block['length']) || $block['length'] < 6 || $at + $block['length'] > $to) {
                return;
            }
            $start = $at + 6;
            $at += $block['length'];
            if (0x4000 === $block['id']) {
                // The name comes before the blocks, and ends with a zero.
                $end = strpos($bytes, "\0", $start);
                $start = false === $end ? $at : $end + 1;
            }
            if (\in_array($block['id'], [0x4D4D, 0x3D3D, 0x4000, 0x4100], true) && $depth < 8) {
                $this->read3ds($bytes, $start, $at, $depth + 1);
            } elseif (0x4110 === $block['id'] && $start + 2 <= $at) {
                /** @var list<float> $values */
                $values = array_values(unpack('g*', substr($bytes, $start + 2, intdiv($at - $start - 2, 12) * 12)) ?: []);
                for ($number = 0; $number + 2 < \count($values); $number += 3) {
                    $this->add($values[$number], $values[$number + 1], $values[$number + 2]);
                }
            }
        }
    }

    private function add(float $x, float $y, float $z): void
    {
        if (is_finite($x) && is_finite($y) && is_finite($z)) {
            $this->low = [min($this->low[0], $x), min($this->low[1], $y), min($this->low[2], $z)];
            $this->high = [max($this->high[0], $x), max($this->high[1], $y), max($this->high[2], $z)];
        }
    }
}
