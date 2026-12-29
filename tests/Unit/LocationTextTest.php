<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Incoming\LocationText;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LocationTextTest extends TestCase
{
    /** @param list<?string> $expected name, address, postal code, town, country */
    #[TestWith(['Kulturni dom Izmislek, Izmišljena ulica 2, 8270 Krško, Slovenija', ['Kulturni dom Izmislek', 'Izmišljena ulica 2', '8270', 'Krško', 'SI']])]
    #[TestWith(["Kulturni dom\nIzmišljena 2a\n8270 Krško", ['Kulturni dom', 'Izmišljena 2a', '8270', 'Krško', null]])]
    #[TestWith(['Theater Beispiel, Musterstraße 1, A-9020 Klagenfurt, Austria', ['Theater Beispiel', 'Musterstraße 1', '9020', 'Klagenfurt', 'AT']])]
    #[TestWith(['Izmišljena ulica 2, 8270 Krško', [null, 'Izmišljena ulica 2', '8270', 'Krško', null]])]
    #[TestWith(['KD Krško', ['KD Krško', null, null, 'Krško', null]])]
    #[TestWith(['krsko', [null, null, null, 'krsko', null]])]
    #[TestWith(['Škofja Loka', [null, null, null, 'Škofja Loka', null]])]
    #[TestWith(['Dom Škofja Loka', ['Dom Škofja Loka', null, null, 'Škofja Loka', null]])]
    #[TestWith(['Kulturni dom, Neznani Kraj', ['Kulturni dom', null, null, 'Neznani Kraj', null]])]
    #[TestWith(['Celje', [null, null, null, 'Celje', null]])]
    #[TestWith(['Izmišljeni teater', ['Izmišljeni teater', null, null, null, null]])]
    #[TestWith(['Zadružni dom', ['Zadružni dom', null, null, null, null]])]
    #[TestWith(['Dvorana 3', ['Dvorana 3', null, null, null, null]])]
    #[TestWith(['https://meet.example.org/abc', [null, null, null, null, null]])]
    #[TestWith(['', [null, null, null, null, null]])]
    public function testParts(string $text, array $expected): void
    {
        $place = LocationText::read($text, ['Krško', 'Loka', 'Škofja Loka', 'Ljubljana']);

        self::assertSame($expected, [$place->name, $place->address, $place->postalCode, $place->city, $place->country]);
    }
}
