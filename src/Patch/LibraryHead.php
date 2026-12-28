<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/**
 * A type out of a GDTF file, by its names and how many channels it has. What the channels do
 * isn't here: the files belong to whoever made them. The Unbound 512 app writes such types the
 * same way when it shares a patch, and fills the channels in from the file on the phone.
 */
final readonly class LibraryHead
{
    /** What the app calls a type that came from a file. */
    private const string SOURCE = 'Your GDTF file';
    private const int MAX_TEXT = 100;

    private function __construct(
        public string $brand,
        public string $model,
        public string $mode,
        public int $channels,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidVenueFile
     */
    public static function fromData(array $data): self
    {
        $texts = [];
        foreach (['brand', 'model', 'mode'] as $key) {
            $text = \is_string($data[$key] ?? null) ? VenueFileReader::oneLine($data[$key]) : '';
            $texts[] = '' !== $text && mb_strlen($text) <= self::MAX_TEXT ? $text : throw new InvalidVenueFile('patch.editor.unreadable');
        }
        $channels = $data['channels'] ?? null;

        return new self($texts[0], $texts[1], $texts[2], \is_int($channels) && $channels >= 1 && $channels <= VenueFileReader::SLOTS ? $channels : throw new InvalidVenueFile('patch.editor.unreadable'));
    }

    public function name(): string
    {
        return $this->brand.' '.$this->model;
    }

    /** Whether a type in a venue file is this one, also when its channels are known there. */
    public function is(mixed $type, ?int $channels): bool
    {
        $library = $type instanceof \stdClass ? $type->lib ?? null : null;

        return $library instanceof \stdClass && (array) $library === $this->reference() && ($channels ?? $type->count ?? null) === $this->channels;
    }

    public function toType(): \stdClass
    {
        return (object) ['name' => $this->name(), 'lib' => (object) $this->reference(), 'count' => $this->channels];
    }

    /** @return array<string, string> */
    private function reference(): array
    {
        return ['source' => self::SOURCE, 'brand' => $this->brand, 'model' => $this->model, 'mode' => $this->mode];
    }
}
