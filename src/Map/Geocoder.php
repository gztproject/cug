<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Map;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Turns an address into a place on the map with Nominatim, or anything that answers like it.
 *
 * The public server's rules: only when a person asks, one request a second for the whole site,
 * saying who asks, and remembering the answers. It is never asked while somebody types. When it
 * refuses, it is left alone for some hours, because a block ends only after a time without requests.
 */
final readonly class Geocoder
{
    private const int STREET = 26;
    private const int REMEMBER_FOR = 30 * 86400;
    private const int PAUSE_FOR = 12 * 3600;
    private const array REFUSALS = [403, 429];

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheItemPoolInterface $cache,
        #[Target('geocoder.limiter')]
        private RateLimiterFactoryInterface $limiter,
        private LoggerInterface $logger,
        private MapSettings $settings,
        #[Autowire('%env(APP_VERSION)%')]
        private string $version,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $site,
    ) {
    }

    /**
     * Tries the address, then the name of the house, then only the town. A wrong postal code
     * can hide them all, so the town is looked for without it at the end.
     *
     * @return ?FoundLocation null when nothing is found
     *
     * @throws GeocoderUnavailable
     */
    public function locate(string $name, string $address, string $postalCode, string $city, string $country, string $locale): ?FoundLocation
    {
        $queries = [];
        $town = trim(trim($postalCode).' '.trim($city));
        foreach ([[$address, $town], [$name, $town], [$town], [$city]] as $parts) {
            $parts = array_values(array_filter(array_map(trim(...), $parts), static fn (string $part): bool => '' !== $part));
            if ([] !== $parts) {
                $queries[] = implode(', ', $parts);
            }
        }

        foreach (array_unique($queries) as $query) {
            $found = $this->search(mb_substr($query, 0, 250), $country, $locale);
            if (null !== $found) {
                return $found;
            }
        }

        return null;
    }

    private function search(string $query, string $country, string $locale): ?FoundLocation
    {
        $parameters = ['q' => $query, 'format' => 'jsonv2', 'limit' => 1, 'accept-language' => $locale];
        if (1 === preg_match('/^[A-Z]{2}$/', $country)) {
            $parameters['countrycodes'] = strtolower($country);
        }

        $server = hash('xxh128', $this->settings->geocoder);
        $answer = $this->cache->getItem('geocoder.'.$server.'.'.hash('xxh128', serialize($parameters)));
        if ($answer->isHit()) {
            $known = $answer->get();

            return $known instanceof FoundLocation ? $known : null;
        }

        $pause = $this->cache->getItem('geocoder.paused.'.$server);
        if ($pause->isHit()) {
            throw new GeocoderUnavailable();
        }
        try {
            $found = $this->ask($parameters);
        } catch (ExceptionInterface $exception) {
            // Without its text, which holds what was looked for.
            $this->logger->warning('The address lookup at GEOCODER_URL failed: {kind}, {code}', ['kind' => $exception::class, 'code' => $exception->getCode()]);
            if ($exception instanceof HttpExceptionInterface && \in_array($exception->getResponse()->getStatusCode(), self::REFUSALS, true)) {
                $this->cache->save($pause->set(true)->expiresAfter(self::PAUSE_FOR));
                $this->logger->error('The server at GEOCODER_URL refuses this site. It is not asked again for {hours} hours. See "Maps" in the README.', ['hours' => self::PAUSE_FOR / 3600]);
            }

            throw new GeocoderUnavailable(previous: $exception);
        }
        $this->cache->save($answer->set($found)->expiresAfter(self::REMEMBER_FOR));

        return $found;
    }

    /**
     * @param array<string, string|int> $parameters
     *
     * @throws ExceptionInterface
     */
    private function ask(array $parameters): ?FoundLocation
    {
        $this->limiter->create()->reserve()->wait();
        $answer = $this->httpClient->request('GET', $this->settings->geocoder, [
            'query' => $parameters,
            // Which program asks, and which site it runs for. Browsers tell the map server the same.
            'headers' => ['User-Agent' => 'CUG/'.$this->version.' (self-hosted venue notebook)', 'Referer' => $this->site, 'Accept' => 'application/json'],
            'timeout' => 8,
            'max_duration' => 10,
        ])->toArray();

        $best = $answer[0] ?? null;
        if (!\is_array($best) || !is_numeric($best['lat'] ?? null) || !is_numeric($best['lon'] ?? null)) {
            return null;
        }
        $rank = $best['place_rank'] ?? null;
        $label = $best['display_name'] ?? null;

        return new FoundLocation(
            round((float) $best['lat'], 6),
            round((float) $best['lon'], 6),
            \is_string($label) ? mb_substr($label, 0, 300) : '',
            \is_int($rank) && $rank >= self::STREET,
        );
    }
}
