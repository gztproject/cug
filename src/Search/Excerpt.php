<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Search;

/**
 * The few words around what was found, for a result whose name doesn't say why it is there.
 *
 * The database decides what is found. This only looks for the same word again to show it, so when the two
 * disagree about a letter, there is no excerpt, and nothing else changes.
 */
final class Excerpt
{
    /** Letters on each side of the word. */
    private const int AROUND = 44;

    /**
     * @param array<string, ?string> $fields label => text, in the order in which they explain a result best
     * @param list<string>           $words  as typed
     * @param string                 $shown  what the result says anyway
     *
     * @return ?array{label: string, before: string, match: string, after: string}
     */
    public static function of(array $fields, array $words, string $shown): ?array
    {
        $shown = self::fold($shown);
        foreach ($words as $word) {
            $word = self::fold($word);
            if ('' === $word || str_contains($shown, $word)) {
                continue;
            }
            foreach ($fields as $label => $text) {
                $text = trim((string) preg_replace('/\s+/u', ' ', $text ?? ''));
                $at = '' === $text ? false : self::find($text, $word);
                if (false !== $at) {
                    return ['label' => $label, ...self::around($text, $at[0], $at[1])];
                }
            }
        }

        return null;
    }

    /** In small letters and without accents, as the database compares. */
    public static function fold(string $text): string
    {
        // Making one takes far longer than using it.
        /** @var ?\Transliterator $plain */
        static $plain = \Transliterator::create('Latin-ASCII; Lower()');
        $folded = $plain?->transliterate($text);

        return \is_string($folded) ? $folded : mb_strtolower($text);
    }

    /** @return array{int, int}|false where the word begins in the text, and how many of its letters it takes */
    private static function find(string $text, string $word): array|false
    {
        $folded = self::fold($text);
        if (mb_strlen($folded) === mb_strlen($text)) {
            $at = mb_strpos($folded, $word);

            return false === $at ? false : [$at, mb_strlen($word)];
        }

        // A letter became two, such as "ß". Then each one is folded by itself, so that the places still match.
        $letters = mb_str_split($text);
        $starts = [];
        $folded = '';
        foreach ($letters as $index => $letter) {
            $starts[mb_strlen($folded)] = $index;
            $folded .= self::fold($letter);
        }
        $at = mb_strpos($folded, $word);
        if (false === $at) {
            return false;
        }
        while (!isset($starts[$at])) {
            --$at;
        }
        $end = $at + mb_strlen($word);
        $last = \count($letters);
        foreach ($starts as $place => $index) {
            if ($place >= $end) {
                $last = $index;
                break;
            }
        }

        return [$starts[$at], max(1, $last - $starts[$at])];
    }

    /** @return array{before: string, match: string, after: string} */
    private static function around(string $text, int $at, int $length): array
    {
        $from = max(0, $at - self::AROUND);
        $before = mb_substr($text, $from, $at - $from);
        if ($from > 0) {
            // From the next whole word on.
            $space = mb_strpos($before, ' ');
            $before = '… '.(false === $space ? $before : mb_substr($before, $space + 1));
        }
        $after = mb_substr($text, $at + $length, self::AROUND);
        if ($at + $length + self::AROUND < mb_strlen($text)) {
            $space = mb_strrpos($after, ' ');
            $after = (false === $space || 0 === $space ? $after : mb_substr($after, 0, $space)).' …';
        }

        return ['before' => $before, 'match' => mb_substr($text, $at, $length), 'after' => $after];
    }
}
