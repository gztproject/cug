<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Map\Place;

/**
 * Finds venues that may be the same under another name. It only looks at the ones it is given,
 * which are those that the user can see.
 */
final class SimilarVenues
{
    /** In kilometres. Theatres in one town can be close, so this is about one building. */
    private const float NEARBY = 0.15;
    private const int LONGEST_WORD = 5;

    /** @var list<array{id: string, words: list<string>, city: list<string>, place: ?Place}> */
    private array $venues = [];

    /** @param iterable<array{id: string, name: string, city: ?string, latitude: ?float, longitude: ?float}> $venues */
    public function __construct(iterable $venues)
    {
        foreach ($venues as $venue) {
            $city = self::words($venue['city'] ?? '');
            $this->venues[] = [
                'id' => $venue['id'],
                'words' => self::nameWords($venue['name'], $city),
                'city' => $city,
                'place' => self::place($venue['latitude'], $venue['longitude']),
            ];
        }
    }

    /** @return list<string> ids, the most similar first */
    public function to(string $name, ?string $city, ?float $latitude, ?float $longitude): array
    {
        $cityWords = self::words($city ?? '');
        $words = self::nameWords($name, $cityWords);
        $place = self::place($latitude, $longitude);
        $found = [];
        foreach ($this->venues as $venue) {
            $likeness = self::sameTown($cityWords, $venue['city']) ? self::likeness($words, $venue['words']) : 0.0;
            // Without a town on one side, only the same name says anything.
            $similar = [] === $cityWords || [] === $venue['city']
                ? 1.0 === $likeness && \count($words) === \count($venue['words'])
                : $likeness >= 0.65;
            // A cheap look first: a degree is never more than about 111 km.
            $near = null !== $place && null !== $venue['place']
                && abs($place->latitude - $venue['place']->latitude) < 0.01
                && $place->distanceTo($venue['place']) <= self::NEARBY;
            if ($similar || $near) {
                $found[$venue['id']] = $likeness + ($near ? 1.0 : 0.0);
            }
        }
        arsort($found);

        return array_keys($found);
    }

    /** In small letters and without accents, punctuation or double spaces. */
    public static function plain(string $text): string
    {
        // Making one takes far longer than using it, and an import compares thousands of names.
        /** @var ?\Transliterator $latin */
        static $latin = \Transliterator::create('Any-Latin; Latin-ASCII; Lower()');
        $plain = $latin?->transliterate($text);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', \is_string($plain) ? $plain : mb_strtolower($text)));
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        $plain = self::plain($text);

        return '' === $plain ? [] : array_values(array_unique(explode(' ', $plain)));
    }

    /**
     * The beginnings of the words, because "Dom kulture" and "Kulturni dom" are the same house.
     *
     * @param list<string> $city
     *
     * @return list<string>
     */
    private static function nameWords(string $name, array $city): array
    {
        $words = self::words($name);
        // The town says nothing here, unless it is the whole name.
        $words = array_values(array_diff($words, $city)) ?: $words;

        return array_values(array_unique(array_map(static fn (string $word): string => substr($word, 0, self::LONGEST_WORD), $words)));
    }

    /**
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function sameTown(array $a, array $b): bool
    {
        // "Ljubljana" and "Ljubljana Šentvid" may be the same place.
        return [] === array_diff($a, $b) || [] === array_diff($b, $a);
    }

    /**
     * How much of the shorter name is in the longer one.
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function likeness(array $a, array $b): float
    {
        if ([] === $a || [] === $b) {
            return 0.0;
        }

        return \count(array_intersect($a, $b)) / min(\count($a), \count($b));
    }

    private static function place(?float $latitude, ?float $longitude): ?Place
    {
        return null === $latitude || null === $longitude ? null : new Place('', '', null, $latitude, $longitude);
    }
}
