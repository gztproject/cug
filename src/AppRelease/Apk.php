<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\AppRelease;

/** What can be told about an APK without unpacking it. */
final readonly class Apk
{
    /** As the app's releases are named: 0.1.0, 0.1.0-beta.2, 0.1.0-dev.3c4d939. */
    public const string VERSION = '\d{1,4}\.\d{1,4}\.\d{1,4}(?:-[0-9A-Za-z]+(?:\.[0-9A-Za-z]+)*)?';
    private const int LARGEST_LIST = 16 * 1024 * 1024;

    /** Out of a name like unbound512-0.1.0-beta.2.apk, also when a browser has added " (1)" to it. */
    public static function versionIn(string $filename): ?string
    {
        return 1 === preg_match('/(?<![\d.])('.self::VERSION.')/', (string) preg_replace('/\.apk$/i', '', $filename), $found) ? $found[1] : null;
    }

    /** An APK is a ZIP file, and its list of names is at the end. It has to have the app's manifest. */
    public static function isOne(string $path): bool
    {
        $file = fopen($path, 'r');
        if (false === $file) {
            return false;
        }
        try {
            if ("PK\x03\x04" !== fread($file, 4)) {
                return false;
            }
            $size = (int) (fstat($file)['size'] ?? 0);
            // The end of a ZIP file is 22 bytes and a comment of at most 65535.
            $tail = self::part($file, max(0, $size - 65557), 65557);
            $end = strrpos($tail, "PK\x05\x06");
            if (false === $end || \strlen($tail) < $end + 22) {
                return false;
            }
            /** @var array{length: int, offset: int} $list */
            $list = unpack('Vlength/Voffset', $tail, $end + 12);
            if ($list['length'] > self::LARGEST_LIST || $list['offset'] + $list['length'] > $size) {
                return false;
            }

            return self::names(self::part($file, $list['offset'], $list['length']), 'AndroidManifest.xml');
        } finally {
            fclose($file);
        }
    }

    /** Whether the list names exactly this one. A bundle for the store only has it in a folder. */
    private static function names(string $list, string $wanted): bool
    {
        for ($at = 0; $at + 46 <= \strlen($list) && "PK\x01\x02" === substr($list, $at, 4);) {
            /** @var array{name: int, extra: int, comment: int} $lengths */
            $lengths = unpack('vname/vextra/vcomment', $list, $at + 28);
            if (substr($list, $at + 46, $lengths['name']) === $wanted) {
                return true;
            }
            $at += 46 + $lengths['name'] + $lengths['extra'] + $lengths['comment'];
        }

        return false;
    }

    /** @param resource $file */
    private static function part($file, int $offset, int $length): string
    {
        return $length < 1 || 0 !== fseek($file, $offset) ? '' : (string) stream_get_contents($file, $length);
    }
}
