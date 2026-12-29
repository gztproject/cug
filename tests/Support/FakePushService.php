<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** What Google, Mozilla or Apple does between this site and a browser, and what the browser does then. */
final class FakePushService
{
    public const string HOST = '1.0.0.1';

    /** @var array<string, int> the status it answers with instead of "taken", by the name of the device */
    public static array $refused = [];
    /** @var list<array{device: string, headers: list<string>, body: string}> */
    private static array $received = [];
    /** @var array<string, \OpenSSLAsymmetricKey> by the name of the device */
    private static array $keys = [];

    public static function reset(): void
    {
        self::$refused = self::$received = self::$keys = [];
    }

    /** @return array{endpoint: string, public_key: string, auth_token: string} what the browser on this device tells the site */
    public static function device(string $name): array
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']) ?: throw new \RuntimeException();
        self::$keys[$name] = $key;

        return ['endpoint' => 'https://'.self::HOST.'/push/'.$name, 'public_key' => self::encode(self::point($key)), 'auth_token' => self::encode(self::secret($name))];
    }

    /** @param array<string, mixed> $options */
    public static function answer(string $url, array $options): ResponseInterface
    {
        $device = basename($url);
        $headers = \is_array($options['headers'] ?? null) ? array_values(array_filter($options['headers'], is_string(...))) : [];
        self::$received[] = ['device' => $device, 'headers' => $headers, 'body' => \is_string($options['body'] ?? null) ? $options['body'] : ''];

        return new MockResponse('', ['http_code' => self::$refused[$device] ?? 201]);
    }

    /** @return list<string> */
    public static function headers(): array
    {
        return self::$received[0]['headers'] ?? [];
    }

    /** @return list<array{device: string, title: string, text: string, path: string, tag: string}> what the devices show, since the last time this was asked */
    public static function shown(): array
    {
        $shown = [];
        foreach (self::$received as $message) {
            /** @var array{title: string, text: string, path: string, tag: string} $news */
            $news = json_decode(self::decrypt($message['device'], $message['body']), true, flags: \JSON_THROW_ON_ERROR);
            $shown[] = ['device' => $message['device'], ...$news];
        }
        self::$received = [];

        return $shown;
    }

    /** As a browser does it, RFC 8291. */
    private static function decrypt(string $device, string $body): string
    {
        [$salt, $length] = [substr($body, 0, 16), \ord($body[20])];
        [$theirs, $sealed] = [substr($body, 21, $length), substr($body, 21 + $length)];
        // The point on the curve, in the frame that OpenSSL wants around it.
        $frame = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$theirs;
        $shared = openssl_pkey_derive("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($frame), 64, "\n")."-----END PUBLIC KEY-----\n", self::$keys[$device]);
        $key = hash_hkdf('sha256', (string) $shared, 32, "WebPush: info\0".self::point(self::$keys[$device]).$theirs, self::secret($device));
        $text = openssl_decrypt(
            substr($sealed, 0, -16),
            'aes-128-gcm',
            hash_hkdf('sha256', $key, 16, "Content-Encoding: aes128gcm\0", $salt),
            \OPENSSL_RAW_DATA,
            hash_hkdf('sha256', $key, 12, "Content-Encoding: nonce\0", $salt),
            substr($sealed, -16),
        );

        // The rest hides how long it is.
        return rtrim(false === $text ? throw new \RuntimeException('Not for this device.') : $text, "\0\x02");
    }

    private static function point(\OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);
        $curve = \is_array($details) && \is_array($details['ec'] ?? null) ? $details['ec'] : [];
        \assert(\is_string($curve['x'] ?? null) && \is_string($curve['y'] ?? null));

        return "\x04".str_pad($curve['x'], 32, "\0", \STR_PAD_LEFT).str_pad($curve['y'], 32, "\0", \STR_PAD_LEFT);
    }

    private static function secret(string $device): string
    {
        return substr(hash('sha256', $device, true), 0, 16);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
