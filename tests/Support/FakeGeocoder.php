<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Answers in place of Nominatim, so that no test asks the public server. */
final class FakeGeocoder
{
    /** @var array<string, array{lat: string, lon: string, place_rank: int, display_name: string}> by what is looked for */
    public static array $known = [];
    public static ?int $refusal = null;
    /** @var list<array<array-key, mixed>> */
    public static array $asked = [];

    public static function reset(): void
    {
        self::$known = self::$asked = [];
        self::$refusal = null;
    }

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        self::$asked[] = [...$query, 'headers' => $options['headers'] ?? null];
        if (null !== self::$refusal) {
            return new MockResponse('no', ['http_code' => self::$refusal]);
        }
        $found = self::$known[\is_string($query['q'] ?? null) ? $query['q'] : ''] ?? null;

        return new JsonMockResponse(null === $found ? [] : [$found]);
    }
}
