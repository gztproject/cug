<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Exchange\SimilarVenues;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SimilarVenuesTest extends TestCase
{
    #[TestWith(['Dom kulture Izmislek', 'Izmislek', 'Kulturni dom Izmislek', 'Izmislek', true])]
    #[TestWith(['KULTURNI DOM ČRNA', 'Črna', 'Kulturni dom', 'Crna', true])]
    #[TestWith(['Gledališče Primer, velika dvorana', 'Kranj', 'Gledališče Primer', 'Kranj', true])]
    #[TestWith(['Kulturni dom', 'Kranj', 'Kulturni dom', 'Koper', false])]
    #[TestWith(['Izmišljeni dom', 'Ljubljana', 'Kulturni dom', 'Ljubljana', false])]
    #[TestWith(['Mestno gledališče', 'Ljubljana', 'Športna dvorana', 'Ljubljana', false])]
    #[TestWith(['Dvorana Primer', null, 'Dvorana Primer', 'Kranj', true])]
    #[TestWith(['Dvorana', null, 'Dvorana Primer', 'Kranj', false])]
    public function testByNameAndTown(string $name, ?string $city, string $other, ?string $otherCity, bool $similar): void
    {
        $venues = new SimilarVenues([['id' => 'x', 'name' => $other, 'city' => $otherCity, 'latitude' => null, 'longitude' => null]]);

        self::assertSame($similar ? ['x'] : [], $venues->to($name, $city, null, null));
    }

    public function testByPlace(): void
    {
        $venues = new SimilarVenues([
            ['id' => 'far', 'name' => 'A', 'city' => 'X', 'latitude' => 46.06, 'longitude' => 14.5],
            ['id' => 'near', 'name' => 'B', 'city' => 'X', 'latitude' => 46.0505, 'longitude' => 14.5],
            ['id' => 'nowhere', 'name' => 'C', 'city' => 'X', 'latitude' => null, 'longitude' => null],
        ]);

        self::assertSame(['near'], $venues->to('Nekaj drugega', 'Drugje', 46.05, 14.5));
        self::assertSame([], $venues->to('Nekaj drugega', 'Drugje', null, null));
    }

    public function testTheMostSimilarComesFirst(): void
    {
        $venues = new SimilarVenues([
            ['id' => 'less', 'name' => 'Kulturni dom Primer Staro', 'city' => 'Kranj', 'latitude' => null, 'longitude' => null],
            ['id' => 'more', 'name' => 'Kulturni dom Primer', 'city' => 'Kranj', 'latitude' => 46.05, 'longitude' => 14.5],
        ]);

        self::assertSame(['more', 'less'], $venues->to('Kulturni dom Primer', 'Kranj', 46.05, 14.5));
    }
}
