<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Answers like gdtf-share.com, with invented fixtures. */
final class FakeGdtfShare
{
    public const string USER = 'nina.primer';
    public const string PASSWORD = 'izmišljeno & geslo';

    public static bool $isDown = false;
    /** As if they had changed it over there. */
    public static bool $hasNewPassword = false;
    /** @var list<string> */
    public static array $asked = [];

    public static function reset(): void
    {
        self::$isDown = self::$hasNewPassword = false;
        self::$asked = [];
    }

    /** @param array<string, mixed> $options */
    public static function answer(string $method, string $url, array $options): ResponseInterface
    {
        $function = basename((string) parse_url($url, \PHP_URL_PATH));
        self::$asked[] = $method.' '.$function;
        // The real one calls its JSON "text/html".
        $say = static fn (array $data, int $status = 200, array $headers = []): MockResponse => new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => $status, 'response_headers' => ['Content-Type: text/html; charset=UTF-8', ...$headers]]);
        if (self::$isDown) {
            return new MockResponse('<h1>Vzdrževanje</h1>', ['http_code' => 503]);
        }
        if ('login.php' === $function) {
            $sent = json_decode(\is_string($options['body'] ?? null) ? $options['body'] : '', true);

            return !self::$hasNewPassword && $sent === ['user' => rawurlencode(self::USER), 'password' => rawurlencode(self::PASSWORD)]
                ? $say(['result' => true, 'notice' => ''], headers: ['Set-Cookie: PHPSESSID=abc123; path=/; secure; HttpOnly', 'Set-Cookie: old=deleted; expires=Thu, 01-Jan-1970 00:00:01 GMT'])
                : $say(['result' => false, 'error' => 'No valid user or password provided.'], 401);
        }
        $headers = \is_array($options['headers'] ?? null) ? $options['headers'] : [];

        return \in_array('Cookie: PHPSESSID=abc123', $headers, true) ? $say(['result' => true, 'list' => self::fixtures()]) : $say(['result' => false, 'error' => 'Unauthorized.'], 401);
    }

    /** @return list<mixed> */
    private static function fixtures(): array
    {
        $fixture = static fn (string $brand, string $model, string $uploader, string $changed, array $modes): array => [
            'rid' => 1, 'fixture' => $model, 'manufacturer' => $brand, 'revision' => 'r', 'creationDate' => $changed, 'lastModified' => $changed, 'uploader' => $uploader, 'rating' => '4.1', 'version' => '1.2', 'creator' => 'nekdo', 'uuid' => 'x', 'filesize' => 1000,
            'modes' => array_map(static fn (string $name, mixed $channels): array => ['name' => $name, 'dmxfootprint' => $channels], array_keys($modes), $modes),
        ];

        return [
            $fixture('Žarnica', 'Wash 600 LED', 'User', '1700000009', ['Uporabnikov' => 99]),
            $fixture('Žarnica', 'Wash 600 LED', 'Manuf.', '1600000000', ['Stari' => 20]),
            $fixture('Žarnica', 'Wash 600 LED', 'Manuf.', '1700000000', ['Osnovni' => 22, 'Razširjeni' => '37', 'Prevelik' => 900]),
            $fixture('Izmislek', 'Wash 600', 'User', '1700000000', ['Mode 1' => 16]),
            $fixture('Izmislek', 'Žarek', 'User', '1700000000', ['Mode 1' => 24]),
            $fixture('Izmislek', 'Brez načinov', 'User', '1700000000', []),
            $fixture('', 'Brez proizvajalca', 'User', '1700000000', ['A' => 1]),
            'pokvarjeno', ['modes' => 'x'], null,
        ];
    }
}
