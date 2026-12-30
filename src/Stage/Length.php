<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Stage;

/** Lengths are kept in whole millimetres and read in metres. */
final readonly class Length
{
    /** "1,25 m" for 1250, written as the reader's language does. */
    public static function metres(int $millimetres): string
    {
        $number = new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::DECIMAL);
        $number->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 3);

        return $number->format($millimetres / 1000).' m';
    }
}
