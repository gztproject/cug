<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Map;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Where the map pictures and the address lookup come from. Templates know this as "maps". */
final readonly class MapSettings
{
    public const string DEFAULT_TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    public const string DEFAULT_GEOCODER = 'https://nominatim.openstreetmap.org/search';

    public string $tiles;
    public string $attribution;
    public string $geocoder;

    public function __construct(
        #[Autowire('%env(bool:MAPS_ENABLED)%')]
        public bool $enabled,
        #[Autowire('%env(MAP_TILE_URL)%')]
        string $tiles,
        #[Autowire('%env(MAP_ATTRIBUTION)%')]
        string $attribution,
        #[Autowire('%env(GEOCODER_URL)%')]
        string $geocoder,
    ) {
        $this->tiles = $tiles ?: self::DEFAULT_TILES;
        $this->attribution = $attribution ?: '© OpenStreetMap contributors';
        $this->geocoder = $geocoder ?: self::DEFAULT_GEOCODER;
    }
}
