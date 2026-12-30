<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/**
 * What somebody changed in the heads of one revision, as the editor in the browser sends it:
 * {"changed": {"<position in the file>": {"name", "universe", "address", "number", "x", "y", "z", "bar"}},
 *  "removed": [<position>, ...],
 *  "added": [{"type": <index in the file, a simple type, or {"brand", "model", "mode", "channels"}>,
 *             "name", "universe", "address", "number", "x", "y", "z", "bar"}, ...]}.
 *
 * Only what is changed, because the rest stays as it is in the file. Whether the positions and
 * types are there, VenueFileEditor finds out.
 *
 * An address of null takes it away, and the universe with it: a head may be on the plot before it is
 * patched. "x" and "y" are where it is, in millimetres as in the file, and come together; "z" is how
 * high and "bar" what it is on. Null takes each of them away.
 *
 * @phpstan-type Values array{name?: string, universe?: ?int, address?: ?int, number?: ?int, x?: ?int, y?: ?int, z?: ?int, bar?: ?string}
 */
final readonly class HeadChanges
{
    public const int MAX_NAME = 80;
    public const int MAX_NUMBER = 999_999;
    private const int MAX_BYTES = 2 * 1024 * 1024;
    private const array PLACE = ['x' => true, 'y' => true, 'z' => true, 'bar' => true];

    /**
     * @param array<int, Values>                                                                                                                                       $changed
     * @param list<int>                                                                                                                                                $removed
     * @param list<array{type: int|SimpleHead|LibraryHead, name: string, universe?: ?int, address?: ?int, number?: ?int, x?: ?int, y?: ?int, z?: ?int, bar?: ?string}> $added
     */
    public function __construct(
        public array $changed = [],
        public array $removed = [],
        public array $added = [],
    ) {
    }

    /** @throws InvalidVenueFile */
    public static function fromJson(string $json): self
    {
        $data = \strlen($json) > self::MAX_BYTES ? null : json_decode($json, true, 8);
        if (!\is_array($data)) {
            throw new InvalidVenueFile('patch.editor.unreadable');
        }
        $changed = [];
        foreach (self::list($data, 'changed') as $position => $values) {
            if (!\is_int($position) || $position < 0 || !\is_array($values)) {
                throw new InvalidVenueFile('patch.editor.unreadable');
            }
            $read = self::values($values);
            if ([] !== $read) {
                $changed[$position] = $read;
            }
        }
        $removed = [];
        foreach (self::list($data, 'removed') as $position) {
            $removed[] = \is_int($position) && $position >= 0 ? $position : throw new InvalidVenueFile('patch.editor.unreadable');
        }
        $added = [];
        foreach (self::list($data, 'added') as $values) {
            $type = \is_array($values) ? $values['type'] ?? null : null;
            $type = match (true) {
                \is_string($type) => SimpleHead::tryFrom($type),
                \is_array($type) => LibraryHead::fromData($type),
                default => $type,
            };
            $read = \is_array($values) ? self::values($values) : [];
            // With an address and a universe, or without both.
            if (!\is_int($type) && !$type instanceof SimpleHead && !$type instanceof LibraryHead || !isset($read['name']) || isset($read['address']) !== isset($read['universe'])) {
                throw new InvalidVenueFile('patch.editor.unreadable');
            }
            // What a new head doesn't have isn't written at all.
            $added[] = ['type' => $type, ...array_filter($read, static fn (mixed $value): bool => null !== $value)];
        }

        return new self($changed, array_values(array_unique($removed)), $added);
    }

    public function isEmpty(): bool
    {
        return [] === $this->changed && [] === $this->removed && [] === $this->added;
    }

    /**
     * Whether they put something into the file that only version 2 of it has: a place, a height, a bar,
     * or a head without an address. An app from before that version can't open such a file.
     */
    public function makesAPlot(): bool
    {
        foreach ($this->changed as $values) {
            if ([] !== array_filter(array_intersect_key($values, self::PLACE), static fn (mixed $value): bool => null !== $value) || \array_key_exists('address', $values) && null === $values['address']) {
                return true;
            }
        }

        return array_any($this->added, static fn (array $values): bool => !isset($values['address']) || [] !== array_intersect_key($values, self::PLACE));
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function list(array $data, string $key): array
    {
        $list = $data[$key] ?? [];
        if (!\is_array($list) || \count($list) > VenueFileReader::MAX_HEADS) {
            throw new InvalidVenueFile('patch.editor.unreadable');
        }

        return $list;
    }

    /**
     * @param array<array-key, mixed> $given
     *
     * @return Values
     */
    private static function values(array $given): array
    {
        $values = [];
        if (\array_key_exists('name', $given)) {
            $name = \is_string($given['name']) ? VenueFileReader::oneLine($given['name']) : '';
            if ('' === $name || mb_strlen($name) > self::MAX_NAME) {
                throw new InvalidVenueFile('patch.editor.name', ['limit' => self::MAX_NAME]);
            }
            $values['name'] = $name;
        }
        // No address, no universe: a head that isn't patched is on none.
        $isUnpatched = \array_key_exists('address', $given) && null === $given['address'];
        foreach (['universe' => VenueFileReader::MAX_UNIVERSE, 'address' => VenueFileReader::SLOTS] as $key => $limit) {
            if ($isUnpatched) {
                $values[$key] = null;
            } elseif (\array_key_exists($key, $given)) {
                $value = $given[$key];
                $values[$key] = \is_int($value) && $value >= 1 && $value <= $limit ? $value : throw new InvalidVenueFile('patch.editor.'.$key, ['limit' => $limit]);
            }
        }
        if (\array_key_exists('number', $given)) {
            $value = $given['number'];
            $values['number'] = null === $value || \is_int($value) && $value >= 0 && $value <= self::MAX_NUMBER ? $value : throw new InvalidVenueFile('patch.editor.number', ['limit' => self::MAX_NUMBER]);
        }
        // Where it is: from the middle of the front edge to the right and to the back, both or neither.
        if (\array_key_exists('x', $given) || \array_key_exists('y', $given)) {
            $x = $given['x'] ?? null;
            $y = $given['y'] ?? null;
            $isTakenAway = null === $x && null === $y;
            if (!\array_key_exists('x', $given) || !\array_key_exists('y', $given) || !$isTakenAway && !(self::within($x, VenueFileReader::MAX_REACH) && self::within($y, VenueFileReader::MAX_REACH))) {
                throw new InvalidVenueFile('patch.editor.place', ['limit' => intdiv(VenueFileReader::MAX_REACH, 1000)]);
            }
            $values['x'] = $isTakenAway ? null : $x;
            $values['y'] = $isTakenAway ? null : $y;
        }
        if (\array_key_exists('z', $given)) {
            $z = $given['z'];
            $values['z'] = null === $z || self::within($z, VenueFileReader::MAX_HEIGHT) ? $z : throw new InvalidVenueFile('patch.editor.height', ['limit' => intdiv(VenueFileReader::MAX_HEIGHT, 1000)]);
        }
        if (\array_key_exists('bar', $given)) {
            $bar = $given['bar'];
            $bar = \is_string($bar) ? VenueFileReader::oneLine($bar) : (null === $bar ? '' : throw new InvalidVenueFile('patch.editor.unreadable'));
            if (mb_strlen($bar) > VenueFileReader::MAX_BAR) {
                throw new InvalidVenueFile('patch.editor.bar', ['limit' => VenueFileReader::MAX_BAR]);
            }
            $values['bar'] = '' === $bar ? null : $bar;
        }

        return $values;
    }

    /** @phpstan-assert-if-true int $value */
    private static function within(mixed $value, int $limit): bool
    {
        return \is_int($value) && $value >= -$limit && $value <= $limit;
    }
}
