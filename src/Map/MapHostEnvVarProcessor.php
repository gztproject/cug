<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Map;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/** The server that map pictures come from, for the content security policy: %env(map_host:MAP_TILE_URL)%. */
final class MapHostEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        if (true !== $getEnv('bool:MAPS_ENABLED')) {
            return 'self';
        }
        $tiles = $getEnv($name);
        $url = parse_url(str_replace('{s}', '*', \is_string($tiles) && '' !== $tiles ? $tiles : MapSettings::DEFAULT_TILES));

        return isset($url['scheme'], $url['host'])
            ? \sprintf('%s://%s%s', $url['scheme'], $url['host'], isset($url['port']) ? ':'.$url['port'] : '')
            : throw new \RuntimeException('MAP_TILE_URL is not an address like https://tiles.example.org/{z}/{x}/{y}.png.');
    }

    public static function getProvidedTypes(): array
    {
        return ['map_host' => 'string'];
    }
}
