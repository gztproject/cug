<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/**
 * Checks a venue file of the Unbound 512 app and reads what the heads table shows.
 *
 * The rules are those of the app, so that what is accepted here opens there. The file may come
 * from anyone, so nothing in it is trusted.
 */
final class VenueFileReader
{
    public const EXTENSION = 'u512venue';
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_HEADS = 4096;
    public const MAX_NAME = 60;
    public const MAX_NOTES = 4000;

    private const FORMAT = 'unbound512-venue';
    /**
     * Version 2 adds a place for a head, heads without an address, and the size of the stage, as agreed
     * with the app. A file is version 2 only when it needs to be, so that an older app keeps opening
     * plain patches. docs/decisions.md has the rules.
     */
    public const VERSION = 2;
    public const WITH_PLOT = 2;
    public const MAX_UNIVERSE = 63999;
    public const SLOTS = 512;
    /** A kilometre to each side, and a hundred metres up or down, where a pit is: millimetres. */
    public const MAX_REACH = 1_000_000;
    public const MAX_HEIGHT = 100_000;
    public const MAX_BAR = 80;
    /** Far above any real patch. Millions of tiny lists would fit in 8 MiB, but not in memory once read. */
    private const MAX_NESTED = 500_000;

    /** @throws InvalidVenueFile */
    public function read(string $bytes): VenueFile
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidVenueFile('patch.refused.too_large', ['size' => self::MAX_BYTES / 1024 / 1024]);
        }
        if (substr_count($bytes, '[') + substr_count($bytes, '{') > self::MAX_NESTED) {
            throw new InvalidVenueFile('patch.refused.damaged');
        }
        // The app's reader skips a byte order mark too. Read as objects, so that {"0": ...} isn't taken for a list.
        $json = json_decode(str_starts_with($bytes, "\u{FEFF}") ? substr($bytes, 3) : $bytes);
        if (!$json instanceof \stdClass || self::FORMAT !== ($json->format ?? null)) {
            throw new InvalidVenueFile('patch.refused.not_a_venue_file');
        }
        $version = $json->version ?? null;
        if (!\is_int($version) || $version < 1) {
            throw new InvalidVenueFile('patch.refused.not_a_venue_file');
        }
        $id = $json->id ?? null;
        $id = \is_string($id) && 1 === preg_match('/^[0-9a-f]{16}$/D', $id) ? $id : null;
        // The rest may look different in a version this server doesn't know, so it is stored unread.
        if ($version > self::VERSION) {
            return new VenueFile($version, $id);
        }

        $name = $json->name ?? null;
        $notes = $json->notes ?? '';
        $patch = $json->patch ?? null;
        if (null === $id || !\is_string($name) || !\is_string($notes) || !$patch instanceof \stdClass) {
            throw new InvalidVenueFile('patch.refused.not_a_venue_file');
        }
        $name = self::oneLine($name);
        if (mb_strlen($name) > self::MAX_NAME) {
            throw new InvalidVenueFile('patch.refused.name_too_long', ['limit' => self::MAX_NAME]);
        }
        if (mb_strlen($notes) > self::MAX_NOTES) {
            throw new InvalidVenueFile('patch.refused.notes_too_long', ['limit' => self::MAX_NOTES]);
        }

        return new VenueFile($version, $id, '' === $name ? null : $name, '' === trim($notes) ? null : trim($notes), ...$this->heads($patch, $version), stage: $version >= self::WITH_PLOT ? self::stage($patch->stage ?? null) : null);
    }

    /** @return array{heads: list<PatchHead>, types: list<?HeadType>} */
    private function heads(\stdClass $patch, int $version): array
    {
        $items = $patch->heads ?? null;
        $types = $patch->types ?? null;
        if (!\is_array($items) || !\is_array($types)) {
            throw new InvalidVenueFile('patch.refused.damaged');
        }
        if (\count($items) > self::MAX_HEADS) {
            throw new InvalidVenueFile('patch.refused.too_many_heads', ['limit' => self::MAX_HEADS]);
        }
        $types = array_map($this->type(...), array_values($types));
        $heads = [];
        foreach (array_values($items) as $index => $item) {
            // Not left out: somebody at the venue would miss it.
            $heads[] = $this->head($item, $index, $types, $version) ?? throw new InvalidVenueFile('patch.refused.damaged_head', ['position' => $index + 1]);
        }
        // Those without an address come last, by their number and name.
        $order = static fn (PatchHead $head): array => $head->isPatched()
            ? [0, $head->universe, $head->address, $head->number, '']
            : [1, 0, 0, $head->number ?? \PHP_INT_MAX, mb_strtolower($head->name)];
        usort($heads, static fn (PatchHead $a, PatchHead $b): int => $order($a) <=> $order($b));

        return ['heads' => $heads, 'types' => $types];
    }

    /** @param list<?HeadType> $types */
    private function head(mixed $item, int $position, array $types, int $version): ?PatchHead
    {
        if (!$item instanceof \stdClass) {
            return null;
        }
        $index = $item->type ?? -1;
        $type = \is_int($index) ? $types[$index] ?? null : null;
        $name = $item->name ?? null;
        $address = $item->address ?? null;
        $number = $item->number ?? null;
        $universe = $item->universe ?? null;
        $universe = \is_int($universe) && $universe > 0 ? $universe : 1;
        if (null === $type || !\is_int($item->id ?? null) || !\is_string($name)) {
            return null;
        }
        if (null === $address) {
            // Before version 2 every head had an address, and the app of that time calls a file damaged without one.
            if ($version < self::WITH_PLOT) {
                return null;
            }
            // The universe goes with the address. One that is there all the same says nothing.
            $universe = null;
        } elseif (!\is_int($address) || $address < 1 || $address > self::SLOTS || $universe > self::MAX_UNIVERSE) {
            return null;
        }
        $place = $version >= self::WITH_PLOT ? self::place($item) : [];

        return new PatchHead(\is_int($number) ? $number : null, mb_substr(self::oneLine($name), 0, 80), $type->name, $type->mode, $universe, $address, $type->channels, $position, $index, ...$place);
    }

    /**
     * Where a head is. What can't be read of it is left out and the head stays: without its place a head
     * is still on the patch, and a refused file would be no patch at all at the venue.
     *
     * @return array{x?: int, y?: int, z?: int, bar?: string}
     */
    private static function place(\stdClass $head): array
    {
        $place = [];
        $x = self::within($head->x ?? null, -self::MAX_REACH, self::MAX_REACH);
        $y = self::within($head->y ?? null, -self::MAX_REACH, self::MAX_REACH);
        if (null !== $x && null !== $y) {
            $place['x'] = $x;
            $place['y'] = $y;
        }
        $z = self::within($head->z ?? null, -self::MAX_HEIGHT, self::MAX_HEIGHT);
        if (null !== $z) {
            $place['z'] = $z;
        }
        $bar = \is_string($head->bar ?? null) ? mb_substr(self::oneLine($head->bar), 0, self::MAX_BAR) : '';
        if ('' !== $bar) {
            $place['bar'] = $bar;
        }

        return $place;
    }

    /** @return ?array{width: int, depth: int} */
    private static function stage(mixed $stage): ?array
    {
        if (!$stage instanceof \stdClass) {
            return null;
        }
        $width = self::within($stage->width ?? null, 1, self::MAX_REACH);
        $depth = self::within($stage->depth ?? null, 1, self::MAX_REACH);

        return null !== $width && null !== $depth ? ['width' => $width, 'depth' => $depth] : null;
    }

    /** The value, if it is a whole number from $from to $to. */
    private static function within(mixed $value, int $from, int $to): ?int
    {
        return \is_int($value) && $value >= $from && $value <= $to ? $value : null;
    }

    private function type(mixed $type): ?HeadType
    {
        if (!$type instanceof \stdClass || !\is_string($type->name ?? null)) {
            return null;
        }
        $channels = $type->channels ?? null;
        $roles = $type->roles ?? null;
        $count = match (true) {
            // Each channel is a list of at least five values.
            \is_array($channels) => array_all($channels, static fn (mixed $channel): bool => \is_array($channel) && \count($channel) >= 5) ? \count($channels) : 0,
            \is_array($roles) => \count($roles),
            // Channels out of a fixture file of the user's own stay on their phone. Only their number goes along.
            null === $channels && null === $roles && \is_int($type->count ?? null) => $type->count,
            default => 0,
        };
        if ($count < 1 || $count > self::SLOTS) {
            return null;
        }
        $library = $type->lib ?? null;
        $mode = $library instanceof \stdClass && \is_string($library->mode ?? null) ? mb_substr(self::oneLine($library->mode), 0, 80) : '';
        $name = mb_substr(self::oneLine($type->name), 0, 120);

        return new HeadType($name, '' === $mode || str_contains($name, $mode) ? null : $mode, $count);
    }

    /** As the app cleans names, and without anything else that can't be shown. */
    public static function oneLine(string $text): string
    {
        return trim((string) preg_replace('/[\p{Cc}\x{2028}\x{2029}]+/u', ' ', $text));
    }
}
