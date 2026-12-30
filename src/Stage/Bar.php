<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Stage;

use App\Enum\BarKind;
use App\Patch\VenueFileReader;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A fly bar, a truss, a boom or another place of a space where lights go. A head of a patch names it.
 *
 * Lengths are whole millimetres, as in a venue file, and measured the same way: from the middle of the
 * front edge of the stage, to the right as the audience sees it and away from the audience.
 */
final class Bar
{
    /** Kilograms. */
    public const int MAX_LOAD = 100_000;

    #[Assert\NotBlank]
    #[Assert\Length(max: VenueFileReader::MAX_BAR)]
    public string $name = '';

    public BarKind $kind = BarKind::FlyBar;

    /** How far behind the front edge of the stage. Negative in front of it, as a bridge above the audience is. */
    #[Assert\Range(min: -VenueFileReader::MAX_REACH, max: VenueFileReader::MAX_REACH, notInRangeMessage: 'bar.too_far')]
    public ?int $distance = null;

    /** Where its middle is, to the right of the middle of the stage. Nothing means in the middle. */
    #[Assert\Range(min: -VenueFileReader::MAX_REACH, max: VenueFileReader::MAX_REACH, notInRangeMessage: 'bar.too_far')]
    public ?int $offset = null;

    #[Assert\Range(min: 1, max: VenueFileReader::MAX_REACH, notInRangeMessage: 'bar.bad_length')]
    public ?int $length = null;

    /** Above the stage floor, where it is when lights are on it. */
    #[Assert\Range(min: -VenueFileReader::MAX_HEIGHT, max: VenueFileReader::MAX_HEIGHT, notInRangeMessage: 'bar.too_high')]
    public ?int $height = null;

    /** What it may carry, in kilograms. */
    #[Assert\Range(min: 0, max: self::MAX_LOAD, notInRangeMessage: 'bar.bad_load')]
    public ?int $load = null;

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        $bar = new self();
        $name = $data['name'] ?? '';
        $bar->name = \is_string($name) ? $name : '';
        $kind = $data['kind'] ?? null;
        $bar->kind = (\is_string($kind) ? BarKind::tryFrom($kind) : null) ?? BarKind::FlyBar;
        foreach (['distance', 'offset', 'length', 'height', 'load'] as $field) {
            $value = $data[$field] ?? null;
            $bar->{$field} = \is_int($value) ? $value : null;
        }

        return $bar;
    }

    /** @return array{name: string, kind: string, distance: ?int, offset: ?int, length: ?int, height: ?int, load: ?int} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'kind' => $this->kind->value, 'distance' => $this->distance, 'offset' => $this->offset, 'length' => $this->length, 'height' => $this->height, 'load' => $this->load];
    }

    /**
     * As files for other installations and the API have it: lengths in metres, like every other length there.
     *
     * @return array{name: string, kind: string, distance: ?float, offset: ?float, length: ?float, height: ?float, load: ?int}
     */
    public function toMetres(): array
    {
        $metres = static fn (?int $millimetres): ?float => null === $millimetres ? null : $millimetres / 1000;

        return ['name' => $this->name, 'kind' => $this->kind->value, 'distance' => $metres($this->distance), 'offset' => $metres($this->offset), 'length' => $metres($this->length), 'height' => $metres($this->height), 'load' => $this->load];
    }

    /** The name as a head of a patch may have typed it: capitals and spaces don't count. */
    public static function key(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', mb_trim($name)));
    }
}
