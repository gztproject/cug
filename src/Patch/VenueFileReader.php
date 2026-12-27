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
    private const VERSION = 1;
    private const MAX_UNIVERSE = 63999;
    private const SLOTS = 512;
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
        $name = $this->oneLine($name);
        if (mb_strlen($name) > self::MAX_NAME) {
            throw new InvalidVenueFile('patch.refused.name_too_long', ['limit' => self::MAX_NAME]);
        }
        if (mb_strlen($notes) > self::MAX_NOTES) {
            throw new InvalidVenueFile('patch.refused.notes_too_long', ['limit' => self::MAX_NOTES]);
        }

        return new VenueFile($version, $id, '' === $name ? null : $name, '' === trim($notes) ? null : trim($notes), $this->heads($patch));
    }

    /** @return list<PatchHead> */
    private function heads(\stdClass $patch): array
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
            $heads[] = $this->head($item, $types) ?? throw new InvalidVenueFile('patch.refused.damaged_head', ['position' => $index + 1]);
        }
        usort($heads, static fn (PatchHead $a, PatchHead $b): int => [$a->universe, $a->address, $a->number] <=> [$b->universe, $b->address, $b->number]);

        return $heads;
    }

    /** @param list<?array{name: string, mode: ?string, channels: int}> $types */
    private function head(mixed $item, array $types): ?PatchHead
    {
        if (!$item instanceof \stdClass) {
            return null;
        }
        $index = $item->type ?? null;
        $type = \is_int($index) ? $types[$index] ?? null : null;
        $name = $item->name ?? null;
        $address = $item->address ?? null;
        $number = $item->number ?? null;
        $universe = $item->universe ?? null;
        $universe = \is_int($universe) && $universe > 0 ? $universe : 1;
        if (null === $type || !\is_int($item->id ?? null) || !\is_string($name) || !\is_int($address) || $address < 1 || $address > self::SLOTS || $universe > self::MAX_UNIVERSE) {
            return null;
        }

        return new PatchHead(\is_int($number) ? $number : null, mb_substr($this->oneLine($name), 0, 80), $type['name'], $type['mode'], $universe, $address, $type['channels']);
    }

    /** @return ?array{name: string, mode: ?string, channels: int} */
    private function type(mixed $type): ?array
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
        $mode = $library instanceof \stdClass && \is_string($library->mode ?? null) ? mb_substr($this->oneLine($library->mode), 0, 80) : '';
        $name = mb_substr($this->oneLine($type->name), 0, 120);

        return ['name' => $name, 'mode' => '' === $mode || str_contains($name, $mode) ? null : $mode, 'channels' => $count];
    }

    /** As the app cleans names, and without anything else that can't be shown. */
    private function oneLine(string $text): string
    {
        return trim((string) preg_replace('/[\p{Cc}\x{2028}\x{2029}]+/u', ' ', $text));
    }
}
