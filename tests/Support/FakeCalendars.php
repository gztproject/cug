<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** A server with calendars on it that others share. */
final class FakeCalendars
{
    /** An address on the internet, because names would be looked up. Nothing is ever sent there. */
    public const string HOST = '1.1.1.1';

    /** @var array<string, string|int> what is there, or the status it answers with, by the address */
    public static array $files = [];
    /** @var list<string> */
    public static array $asked = [];

    public static function reset(): void
    {
        self::$files = self::$asked = [];
    }

    /** @param string ...$events the lines of each, without its frame */
    public static function put(string $name, string ...$events): string
    {
        $url = 'https://'.self::HOST.'/'.rawurlencode($name).'.ics';
        self::$files[$url] = self::calendar($events, $name);

        return $url;
    }

    /** @param array<array-key, string> $events */
    public static function calendar(array $events, string $name = 'Koledar'): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Izmišljeno//SL', 'X-WR-CALNAME:'.$name];
        foreach ($events as $event) {
            array_push($lines, 'BEGIN:VEVENT', ...explode("\n", $event), ...['END:VEVENT']);
        }

        return implode("\r\n", [...$lines, 'END:VCALENDAR', '']);
    }

    /** @param array<string, mixed> $options */
    public static function answer(string $url, array $options): ResponseInterface
    {
        self::$asked[] = $url;
        $file = self::$files[$url] ?? 404;
        if (\is_int($file)) {
            return new MockResponse('no', ['http_code' => $file]);
        }
        $etag = '"'.md5($file).'"';
        $headers = \is_array($options['headers'] ?? null) ? $options['headers'] : [];

        return \in_array('If-None-Match: '.$etag, $headers, true)
            ? new MockResponse('', ['http_code' => 304])
            : new MockResponse($file, ['response_headers' => ['Content-Type: text/calendar; charset=UTF-8', 'ETag: '.$etag]]);
    }
}
