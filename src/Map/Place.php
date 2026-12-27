<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Map;

use App\Entity\Venue;

/** A venue as a point on a map. */
final readonly class Place
{
    private const float EARTH_RADIUS_KM = 6371.0;

    public function __construct(
        public string $id,
        public string $name,
        public ?string $city,
        public float $latitude,
        public float $longitude,
        public ?float $distance = null,
        public bool $dueForCheck = false,
    ) {
    }

    public static function of(Venue $venue, \DateTimeImmutable $now): self
    {
        return new self($venue->getId()->toRfc4122(), $venue->getName(), $venue->getCity(), $venue->getLatitude() ?? 0.0, $venue->getLongitude() ?? 0.0, dueForCheck: $venue->isDueForCheck($now));
    }

    /**
     * @param list<self> $places
     *
     * @return list<self> the ones within so many kilometres of this one, nearest first
     */
    public function nearest(array $places, float $within, int $limit): array
    {
        $near = [];
        foreach ($places as $place) {
            $distance = $this->distanceTo($place);
            if ($place->id !== $this->id && $distance <= $within) {
                $near[] = new self($place->id, $place->name, $place->city, $place->latitude, $place->longitude, $distance);
            }
        }
        usort($near, static fn (self $a, self $b): int => $a->distance <=> $b->distance);

        return \array_slice($near, 0, $limit);
    }

    /** In kilometres, as the crow flies. */
    public function distanceTo(self $other): float
    {
        $dLat = deg2rad($other->latitude - $this->latitude);
        $dLng = deg2rad($other->longitude - $this->longitude);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($other->latitude)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }
}
