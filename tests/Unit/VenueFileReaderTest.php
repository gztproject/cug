<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Patch\InvalidVenueFile;
use App\Patch\PatchHead;
use App\Patch\VenueFileReader;
use App\Tests\Support\SampleVenueFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VenueFileReaderTest extends TestCase
{
    public function testItReadsTheHeadsInTheOrderOfTheirAddresses(): void
    {
        $file = new VenueFileReader()->read(SampleVenueFile::json());

        self::assertSame(1, $file->version);
        self::assertSame(SampleVenueFile::ID, $file->externalId);
        self::assertSame('Hišni rig', $file->name);
        self::assertSame([1, 2], $file->universes());
        self::assertEquals([
            new PatchHead(7, 'Par 1', 'RGBW', null, 1, 1, 4, 2, 0),
            new PatchHead(null, 'Par 2', 'RGBW', null, 1, 5, 4, 1, 0),
            new PatchHead(11, 'Spot <b>1</b>', 'Izmislek Spot 300', 'Razširjeni', 1, 33, 16, 3, 1),
            new PatchHead(21, 'Žarek levo', 'Izmislek Žarek', 'Mode 1', 2, 101, 24, 0, 2),
        ], $file->heads);
    }

    public function testANewerVersionIsKeptUnread(): void
    {
        $file = new VenueFileReader()->read((string) json_encode(['format' => 'unbound512-venue', 'version' => 3, 'id' => SampleVenueFile::ID, 'patch' => 'povsem drugače']));

        self::assertSame(3, $file->version);
        self::assertSame(SampleVenueFile::ID, $file->externalId);
        self::assertNull($file->heads);
        self::assertNull($file->universes());
    }

    public function testVersionTwoMayPlaceHeadsAndLeaveAnAddressOut(): void
    {
        $file = new VenueFileReader()->read(SampleVenueFile::json(
            changes: ['version' => 2],
            patch: ['stage' => ['width' => 10000, 'depth' => 8000]],
            lastHead: ['address' => null, 'universe' => 64000, 'x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => " LX 2\n"],
        ));
        $heads = $file->heads ?? [];

        self::assertSame(2, $file->version);
        self::assertSame(['width' => 10000, 'depth' => 8000], $file->stage);
        self::assertTrue($file->hasPlot());
        self::assertCount(4, $heads);
        // Without an address it comes last, and counts in no universe.
        self::assertSame('Spot <b>1</b>', $heads[3]->name);
        self::assertFalse($heads[3]->isPatched());
        self::assertNull($heads[3]->universe, 'The universe goes with the address, so the one in the file says nothing.');
        self::assertSame([-2500, 4000, 6200, 'LX 2'], [$heads[3]->x, $heads[3]->y, $heads[3]->z, $heads[3]->bar]);
        self::assertSame([1, 2], $file->universes());
        self::assertTrue($heads[0]->isPatched());
        self::assertFalse($heads[0]->hasPlace());
    }

    /** If the two sides drift apart in how they read version 2, this is where it shows. */
    public function testItReadsTheExampleThatTheAppTestsAgainst(): void
    {
        $file = new VenueFileReader()->read(SampleVenueFile::ofTheApp());
        $heads = [];
        foreach ($file->heads ?? [] as $head) {
            $heads[$head->name] = [$head->universe, $head->address, $head->x, $head->y, $head->z, $head->bar];
        }

        self::assertSame(2, $file->version);
        self::assertSame('Example, version 2', $file->name);
        self::assertSame(['width' => 10000, 'depth' => 8000], $file->stage);
        self::assertSame([1, 2], $file->universes());
        // By address, and the two that are only planned at the end: they share a number, so by name.
        self::assertSame([
            'Front left' => [1, 1, -3000, -6500, 5200, 'FOH'],
            'Front right' => [1, 5, 3000, -6500, 5200, 'FOH'],
            // Two at one place, one above the other.
            'Boom low' => [1, 21, -5200, 2000, 600, 'Boom L'],
            'Boom high' => [1, 24, -5200, 2000, 2400, 'Boom L'],
            // Below the stage floor, and on nothing.
            'Pit' => [1, 40, 0, -1200, -1500, null],
            'Height not measured' => [1, 44, 1500, 4000, null, 'LX 2'],
            'Plain, not on the plot' => [1, 60, null, null, null, null],
            'Moving head' => [2, 100, 0, 4000, 6000, 'LX 2'],
            'Planned, no place' => [null, null, null, null, null, null],
            'Planned, on the plot' => [null, null, 2500, 4000, 6000, 'LX 2'],
        ], $heads);
    }

    /** Without its place a head is still on the patch. A refused file would be no patch at all at the venue. */
    public function testAPlaceThatCannotBeReadIsLeftOutAndTheHeadStays(): void
    {
        $read = self::lastHeadOfVersionTwo(...);

        self::assertFalse($read(['x' => 100])->hasPlace());
        self::assertFalse($read(['x' => 1.5, 'y' => 2])->hasPlace());
        self::assertFalse($read(['x' => 1_000_001, 'y' => 0])->hasPlace());
        self::assertTrue($read(['x' => -1_000_000, 'y' => 1_000_000])->hasPlace());
        // As Dart reads it: 5000.0 is not a whole number.
        self::assertFalse(self::lastHeadOfVersionTwo(['x' => 5000.0, 'y' => 0])->hasPlace());
        self::assertTrue($read(['x' => 0, 'y' => 0, 'z' => 100_001])->hasPlace());
        self::assertNull($read(['x' => 0, 'y' => 0, 'z' => 100_001])->z);
        self::assertNull($read(['z' => -100_001])->z);
        self::assertSame(-1500, $read(['z' => -1500])->z, 'An orchestra pit is below the stage floor.');
        self::assertNull($read(['bar' => " \n "])->bar);
        self::assertSame(80, mb_strlen((string) $read(['bar' => str_repeat('š', 200)])->bar));
    }

    /** @param array<string, mixed> $head what the file says about it, on top of the sample */
    private static function lastHeadOfVersionTwo(array $head): PatchHead
    {
        return (new VenueFileReader()->read(SampleVenueFile::json(changes: ['version' => 2], lastHead: $head))->heads ?? [])[2];
    }

    /** As the app of that time: it knows no place, and calls a file without an address damaged. */
    public function testVersionOneKnowsNoPlace(): void
    {
        $file = new VenueFileReader()->read(SampleVenueFile::json(patch: ['stage' => ['width' => 10000, 'depth' => 8000]], lastHead: ['x' => 1, 'y' => 2, 'z' => 3, 'bar' => 'LX 1']));

        self::assertNull($file->stage);
        self::assertFalse($file->hasPlot());
        self::assertNull(($file->heads ?? [])[2]->bar);
    }

    /** The same leniency as in the app: a missing or senseless universe is 1. */
    public function testWhatTheAppForgivesIsForgivenHere(): void
    {
        $read = static fn (string $json) => new VenueFileReader()->read($json);

        self::assertSame(1, $read(SampleVenueFile::json(lastHead: ['universe' => -3]))->heads[2]->universe ?? null);
        self::assertSame(63999, $read(SampleVenueFile::json(lastHead: ['universe' => 63999]))->heads[3]->universe ?? null);
        self::assertCount(4, $read("\u{FEFF}".SampleVenueFile::json())->heads ?? []);
        self::assertSame([], $read(SampleVenueFile::json(patch: ['heads' => [], 'types' => []]))->heads);
        self::assertSame('A B', $read(SampleVenueFile::json("A\n\u{0}\u{2028}B "))->name);
        self::assertCount(4096, $read(SampleVenueFile::json(patch: ['heads' => array_fill(0, 4096, ['id' => 1, 'name' => 'Par', 'address' => 512, 'type' => 0])]))->heads ?? []);
    }

    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $reason, string $contents): void
    {
        try {
            new VenueFileReader()->read($contents);
            self::fail('Accepted.');
        } catch (InvalidVenueFile $problem) {
            self::assertSame('patch.refused.'.$reason, $problem->reason);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        $file = SampleVenueFile::json(...);

        yield 'another kind of file' => ['not_a_venue_file', "PK\x03\x04"];
        yield 'nothing' => ['not_a_venue_file', ''];
        yield 'a list' => ['not_a_venue_file', '[]'];
        yield 'not UTF-8' => ['not_a_venue_file', "\xff\xfe"];
        yield 'nested too deep' => ['not_a_venue_file', str_repeat('[', 100_000)];
        yield 'another format' => ['not_a_venue_file', $file(changes: ['format' => 'unbound512-show'])];
        yield 'version as text' => ['not_a_venue_file', $file(changes: ['version' => '1'])];
        yield 'version 0' => ['not_a_venue_file', $file(changes: ['version' => 0])];
        yield 'an id that is a path' => ['not_a_venue_file', $file(changes: ['id' => '../../etc/passwd'])];
        yield 'an id in capitals' => ['not_a_venue_file', $file(changes: ['id' => '0123456789ABCDEF'])];
        yield 'an id with a line break' => ['not_a_venue_file', $file(changes: ['id' => SampleVenueFile::ID."\n"])];
        yield 'no name' => ['not_a_venue_file', $file(changes: ['name' => null])];
        yield 'no patch' => ['not_a_venue_file', $file(changes: ['patch' => []])];
        yield 'a long name' => ['name_too_long', $file(str_repeat('š', 61))];
        yield 'long notes' => ['notes_too_long', $file(changes: ['notes' => str_repeat('š', 4001)])];
        yield 'too many heads' => ['too_many_heads', $file(patch: ['heads' => array_fill(0, 4097, ['id' => 1, 'name' => 'Par', 'address' => 1, 'type' => 0])])];
        yield 'too large' => ['too_large', str_repeat(' ', VenueFileReader::MAX_BYTES + 1)];
        yield 'a patch that is a list' => ['not_a_venue_file', $file(changes: ['patch' => [1]])];
        yield 'heads that are an object' => ['damaged', str_replace('"heads":[]', '"heads":{}', $file(patch: ['heads' => []]))];
        yield 'types that are an object' => ['damaged', str_replace('"types":[]', '"types":{"0":{"name":"RGB","roles":["red"]}}', $file(patch: ['types' => []]))];
        yield 'an address of 0' => ['damaged_head', $file(lastHead: ['address' => 0])];
        yield 'an address of 513' => ['damaged_head', $file(lastHead: ['address' => 513])];
        yield 'an address as text' => ['damaged_head', $file(lastHead: ['address' => '33'])];
        yield 'no address in version 1' => ['damaged_head', $file(lastHead: ['address' => null])];
        yield 'an address of 0 in version 2' => ['damaged_head', $file(changes: ['version' => 2], lastHead: ['address' => 0])];
        yield 'a universe out of range' => ['damaged_head', $file(lastHead: ['universe' => 64000])];
        yield 'a type that is not there' => ['damaged_head', $file(lastHead: ['type' => 3])];
        yield 'a negative type' => ['damaged_head', $file(lastHead: ['type' => -1])];
        yield 'a head without a name' => ['damaged_head', $file(lastHead: ['name' => null])];
        foreach (['no channels' => ['roles' => []], 'too many channels' => ['count' => 513], 'a count of 0' => ['count' => 0], 'a broken channel' => ['channels' => [['dimmer', null, 0, 255]]], 'nothing about channels' => []] as $what => $type) {
            yield 'a type with '.$what => ['damaged_head', $file(patch: ['types' => [['name' => 'Tip', ...$type]]], lastHead: ['type' => 0])];
        }
    }

    /** 8 MiB of tiny lists would need more memory than a request gets. */
    public function testAFileMadeToFillTheMemoryIsRefusedBeforeItIsRead(): void
    {
        $contents = '{"format":"unbound512-venue","version":2,"x":['.str_repeat('[0],', 2_000_000).'0]}';
        self::assertLessThan(VenueFileReader::MAX_BYTES, \strlen($contents));
        $before = memory_get_usage();
        memory_reset_peak_usage();

        try {
            new VenueFileReader()->read($contents);
            self::fail('Accepted.');
        } catch (InvalidVenueFile $problem) {
            self::assertSame('patch.refused.damaged', $problem->reason);
        }
        self::assertLessThan(20 * 1024 * 1024, memory_get_peak_usage() - $before);
    }
}
