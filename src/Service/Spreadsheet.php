<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

/** A CSV file that Excel opens properly as well. */
final class Spreadsheet
{
    /** Spreadsheets take a cell that begins like this for a formula and would run it. */
    private const string FORMULA = '[=+\-@\t\r\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]';

    /** @param iterable<list<string>> $rows */
    public static function write(iterable $rows): string
    {
        $file = fopen('php://temp', 'r+') ?: throw new \RuntimeException('No memory for a table.');
        // Excel only recognises UTF-8 with this in front, and a semicolon where a comma is for decimals.
        fwrite($file, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($file, array_map(self::quote(...), $row), ';', '"', '', "\r\n");
        }

        return (string) stream_get_contents($file, offset: 0);
    }

    /** Harmless in a spreadsheet: an apostrophe in front makes it a text there. */
    private static function quote(string $value): string
    {
        return (string) preg_replace("/^(?='*".self::FORMULA.')/u', "'", $value);
    }

    /** The same value without that apostrophe. */
    public static function unquote(string $value): string
    {
        return (string) preg_replace("/^'(?='*".self::FORMULA.')/u', '', $value);
    }
}
