<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/**
 * What somebody changed in the heads of one revision, as the editor in the browser sends it:
 * {"changed": {"<position in the file>": {"name", "universe", "address", "number"}},
 *  "removed": [<position>, ...],
 *  "added": [{"type": <index in the file, a simple type, or {"brand", "model", "mode", "channels"}>,
 *             "name", "universe", "address", "number"}, ...]}.
 *
 * Only what is changed, because the rest stays as it is in the file. Whether the positions and
 * types are there, VenueFileEditor finds out.
 *
 * @phpstan-type Values array{name?: string, universe?: int, address?: int, number?: ?int}
 */
final readonly class HeadChanges
{
    public const int MAX_NAME = 80;
    public const int MAX_NUMBER = 999_999;
    private const int MAX_BYTES = 2 * 1024 * 1024;

    /**
     * @param array<int, Values>                                                                                      $changed
     * @param list<int>                                                                                               $removed
     * @param list<array{type: int|SimpleHead|LibraryHead, name: string, universe: int, address: int, number?: ?int}> $added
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
            if (!\is_int($type) && !$type instanceof SimpleHead && !$type instanceof LibraryHead || !isset($read['name'], $read['universe'], $read['address'])) {
                throw new InvalidVenueFile('patch.editor.unreadable');
            }
            $added[] = ['type' => $type, ...$read];
        }

        return new self($changed, array_values(array_unique($removed)), $added);
    }

    public function isEmpty(): bool
    {
        return [] === $this->changed && [] === $this->removed && [] === $this->added;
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
        foreach (['universe' => VenueFileReader::MAX_UNIVERSE, 'address' => VenueFileReader::SLOTS] as $key => $limit) {
            if (\array_key_exists($key, $given)) {
                $value = $given[$key];
                $values[$key] = \is_int($value) && $value >= 1 && $value <= $limit ? $value : throw new InvalidVenueFile('patch.editor.'.$key, ['limit' => $limit]);
            }
        }
        if (\array_key_exists('number', $given)) {
            $value = $given['number'];
            $values['number'] = null === $value || \is_int($value) && $value >= 0 && $value <= self::MAX_NUMBER ? $value : throw new InvalidVenueFile('patch.editor.number', ['limit' => self::MAX_NUMBER]);
        }

        return $values;
    }
}
