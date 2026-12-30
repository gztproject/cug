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

    /**
     * How it is turned, in whole degrees. Nothing or 0 is across the stage, and 90 is along it, as a truss
     * by a side wall is. A positive turn takes the end at the audience's right towards the back wall. The
     * distance and the offset say where its middle is either way.
     */
    #[Assert\Range(min: -90, max: 90, notInRangeMessage: 'bar.bad_angle')]
    public ?int $angle = null;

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
        foreach (['distance', 'offset', 'length', 'angle', 'height', 'load'] as $field) {
            $value = $data[$field] ?? null;
            $bar->{$field} = \is_int($value) ? $value : null;
        }

        return $bar;
    }

    /** @return array{name: string, kind: string, distance: ?int, offset: ?int, length: ?int, angle: ?int, height: ?int, load: ?int} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'kind' => $this->kind->value, 'distance' => $this->distance, 'offset' => $this->offset, 'length' => $this->length, 'angle' => $this->turn(), 'height' => $this->height, 'load' => $this->load];
    }

    /**
     * As files for other installations and the API have it: lengths in metres, like every other length there.
     *
     * @return array{name: string, kind: string, distance: ?float, offset: ?float, length: ?float, angle: ?int, height: ?float, load: ?int}
     */
    public function toMetres(): array
    {
        $metres = static fn (?int $millimetres): ?float => null === $millimetres ? null : $millimetres / 1000;

        return ['name' => $this->name, 'kind' => $this->kind->value, 'distance' => $metres($this->distance), 'offset' => $metres($this->offset), 'length' => $metres($this->length), 'angle' => $this->turn(), 'height' => $metres($this->height), 'load' => $this->load];
    }

    /**
     * The turn that counts, in degrees: above 0 and up to 90, or below 0 and above -90. A boom or a stand
     * is one spot and has none, 0 is the same as nothing, and -90 is the same bar as 90.
     */
    public function turn(): ?int
    {
        return match (true) {
            null === $this->angle, 0 === $this->angle, $this->kind->isSpot() => null,
            -90 === $this->angle => 90,
            default => $this->angle,
        };
    }

    public function isTurned(): bool
    {
        return null !== $this->turn();
    }

    /** Along the stage, from the audience to the back wall. */
    public function isAlong(): bool
    {
        return 90 === $this->turn();
    }

    /**
     * Which way it runs: how far to the right and how far to the back one step along it goes. Never to the
     * left, so that "along it" has one meaning: to the right, and for one along the stage to the back.
     *
     * @return array{float, float}
     */
    public function direction(): array
    {
        $turn = $this->turn();

        return match ($turn) {
            null => [1.0, 0.0],
            90 => [0.0, 1.0],
            default => [cos(deg2rad($turn)), sin(deg2rad($turn))],
        };
    }

    /** How far along it a place is from its middle, in millimetres. Negative towards the end it starts at. */
    public function along(int $x, int $y): float
    {
        [$right, $back] = $this->direction();

        return ($x - ($this->offset ?? 0)) * $right + ($y - ($this->distance ?? 0)) * $back;
    }

    /** The name as a head of a patch may have typed it: capitals and spaces don't count. */
    public static function key(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', mb_trim($name)));
    }
}
