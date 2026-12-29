<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Exchange\SimilarVenues;
use Symfony\Component\Intl\Countries;

/**
 * Where an event is, as people write it: "Kulturni dom Krško, Trg Matije Gubca 2, 8270 Krško, Slovenija"
 * when Google filled it in, and otherwise "KD Krško" or only "Krško".
 */
final readonly class LocationText
{
    private const array LANGUAGES = ['sl', 'en', 'de', 'it', 'hr'];
    /** What only a building or a site is called, in the form of SimilarVenues::plain(). */
    private const string HOUSE = '/\b(\w*dom|\w*dvoran\w*|\w*gledalisc\w*|kult\w*|kc|kd|sng|mgl|sentjakobsko|center|cent\w*|klub|club|kino|\w*oder|\w*sol[ai]|grad|dvorec|park|amfiteater|\w*teat\w*|\w*theat\w*|hotel|hall|\w*halle|\w*haus|house|stadion|arena|muzej|galerija|knjiznica|cerkev|festival\w*|studio|trg|letno|poletno)\b/';

    private function __construct(
        /** Of the building, if there is one and not only a town or a street. */
        public ?string $name = null,
        public ?string $address = null,
        public ?string $postalCode = null,
        public ?string $city = null,
        public ?string $country = null,
    ) {
    }

    /** @param list<string> $towns that are known, because only by that is a town told from a building */
    public static function read(string $text, array $towns): self
    {
        // The link to a meeting isn't a place.
        $text = (string) preg_replace('~https?://\S+~i', '', $text);
        $parts = array_values(array_filter(array_map(static fn (string $part): string => trim($part, " \t.-"), preg_split('/[\n,;]+/', $text) ?: []), static fn (string $part): bool => '' !== $part));

        $country = [] === $parts ? null : self::country($parts[\count($parts) - 1]);
        if (null !== $country) {
            array_pop($parts);
        }
        $postalCode = $city = null;
        foreach (array_reverse($parts, true) as $index => $part) {
            if (1 === preg_match('/^(?:[A-Z]{1,3}-)?(?<code>\d{4,5})\s+(?<town>\p{L}.*)$/u', $part, $found)) {
                [$postalCode, $city] = [$found['code'], $found['town']];
                unset($parts[$index]);
                break;
            }
        }
        $parts = array_values($parts);
        if (null === $city) {
            $index = array_find_key(array_reverse($parts, true), static fn (string $part): bool => null !== self::knownTown($part, $towns, whole: true));
            // Of several parts the last one is the town, also one that nobody has been to.
            $index ??= \count($parts) > 1 && 1 !== preg_match('/\d/', $parts[\count($parts) - 1]) ? \count($parts) - 1 : null;
            if (null !== $index) {
                $city = $parts[$index];
                unset($parts[$index]);
                $parts = array_values($parts);
            }
        }
        $address = null;
        foreach ($parts as $index => $part) {
            if (self::isStreet($part, $index > 0)) {
                $address = $part;
                unset($parts[$index]);
                break;
            }
        }
        $name = array_values($parts)[0] ?? null;
        if (null !== $name && null === $city && 1 === \count($parts) && null === $address && self::soundsLikeTown($name) && null === self::knownTown($name, $towns, whole: false)) {
            [$name, $city] = [null, $name];
        }
        // "KD Krško" says both.
        $city ??= null === $name ? null : self::knownTown($name, $towns, whole: false);

        return new self($name, $address, $postalCode, $city, $country);
    }

    /**
     * @param list<string> $towns
     *
     * @return ?string as it is written among those that are known
     */
    public static function knownTown(string $text, array $towns, bool $whole): ?string
    {
        $text = SimilarVenues::plain($text);
        $found = null;
        foreach ($towns as $town) {
            $plain = SimilarVenues::plain($town);
            // The longest: "Škofja Loka", not "Loka".
            if ('' !== $plain && ($text === $plain || (!$whole && str_contains(' '.$text.' ', ' '.$plain.' '))) && mb_strlen($town) > mb_strlen($found ?? '')) {
                $found = $town;
            }
        }

        return $found;
    }

    /** Of a single name that nobody knows, such as "Celje". Whoever reviews it can put it right. */
    private static function soundsLikeTown(string $name): bool
    {
        return 1 !== preg_match('/\d/', $name) && 1 !== preg_match(self::HOUSE, SimilarVenues::plain($name)) && \count(explode(' ', $name)) <= 4;
    }

    private static function isStreet(string $part, bool $hasNameBefore): bool
    {
        return 1 === preg_match($hasNameBefore ? '/\p{L}.*\s\d+\s*\p{L}?$/u' : '/\b(ulica|cesta|trg|pot|nabrežje|street|road|square|\p{L}*stra(ß|ss)e|\p{L}*gasse|\p{L}*platz|via|piazza)\b.*\s\d+\s*\p{L}?$/iu', $part);
    }

    private static function country(string $text): ?string
    {
        /** @var array<string, string>|null $codes */
        static $codes = null;
        if (null === $codes) {
            $codes = [];
            foreach (self::LANGUAGES as $language) {
                foreach (Countries::getNames($language) as $code => $name) {
                    $codes[SimilarVenues::plain($name)] ??= $code;
                }
            }
        }

        return $codes[SimilarVenues::plain($text)] ?? null;
    }
}
