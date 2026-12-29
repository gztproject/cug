<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Patch\HeadDifference;
use App\Patch\PatchComparer;
use App\Patch\PatchHead;
use PHPUnit\Framework\TestCase;

final class PatchComparerTest extends TestCase
{
    public function testTheSameHeadsInAnotherOrderAreNoChange(): void
    {
        $heads = [self::head(1, 'Par 1', 1, 1), self::head(2, 'Par 2', 1, 5), self::head(null, 'Megla', 2, 1)];

        self::assertSame([], new PatchComparer()->compare($heads, array_reverse($heads)));
    }

    public function testAHeadIsKnownByItsNumberFirst(): void
    {
        $changes = new PatchComparer()->compare(
            [self::head(7, 'Par 1', 1, 1), self::head(8, 'Par 2', 1, 5)],
            [self::head(7, 'Levi par', 2, 101), self::head(8, 'Par 2', 1, 5)],
        );

        self::assertCount(1, $changes);
        self::assertSame(HeadDifference::CHANGED, $changes[0]->what);
        self::assertSame('Levi par', $changes[0]->head->name);
        self::assertSame([
            'patch.head_name' => ['before' => 'Par 1', 'after' => 'Levi par'],
            'patch.head_place' => ['before' => '1.1', 'after' => '2.101'],
        ], $changes[0]->facts);
    }

    /** Four heads called "Par" mustn't be mixed up by their name, and a number that two heads share says nothing. */
    public function testOnlyWhatIsThereOnceCounts(): void
    {
        $changes = new PatchComparer()->compare(
            [self::head(null, 'Par', 1, 1), self::head(null, 'Par', 1, 5), self::head(3, 'Spot', 1, 33), self::head(3, 'Spot', 1, 49)],
            [self::head(1, 'Par', 1, 1), self::head(null, 'Par', 1, 5), self::head(3, 'Spot', 1, 33), self::head(3, 'Spot', 1, 49, 'Izmislek Spot', 'Razširjeni', 16)],
        );

        self::assertCount(2, $changes);
        self::assertSame(['patch.head_number' => ['before' => '', 'after' => '1']], $changes[0]->facts, 'Found by where it is.');
        self::assertSame([
            'patch.head_type' => ['before' => 'RGBW', 'after' => 'Izmislek Spot, Razširjeni'],
            'patch.head_channels' => ['before' => '4', 'after' => '16'],
        ], $changes[1]->facts);
    }

    public function testARenumberedHeadIsFoundByItsName(): void
    {
        $changes = new PatchComparer()->compare([self::head(7, 'Žarek levo', 2, 101)], [self::head(21, 'žarek LEVO', 2, 201)]);

        self::assertCount(1, $changes);
        self::assertSame(['patch.head_number', 'patch.head_name', 'patch.head_place'], array_keys($changes[0]->facts));
    }

    public function testWhatIsLeftOverIsNewOrGone(): void
    {
        $changes = new PatchComparer()->compare(
            [self::head(1, 'Par 1', 1, 1), self::head(2, 'Megla', 1, 20)],
            [self::head(5, 'Stroboskop', 3, 1), self::head(1, 'Par 1', 1, 1)],
        );

        self::assertSame([[HeadDifference::ADDED, 'Stroboskop'], [HeadDifference::GONE, 'Megla']], array_map(static fn (HeadDifference $one): array => [$one->what, $one->head->name], $changes));
        self::assertSame([], $changes[0]->facts);

        self::assertCount(2, new PatchComparer()->compare([], [self::head(1, 'A', 1, 1), self::head(2, 'B', 1, 5)]));
        self::assertSame([], new PatchComparer()->compare([], []));
    }

    private static function head(?int $number, string $name, int $universe, int $address, string $type = 'RGBW', ?string $mode = null, int $channels = 4): PatchHead
    {
        return new PatchHead($number, $name, $type, $mode, $universe, $address, $channels);
    }
}
