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
        $file = new VenueFileReader()->read((string) json_encode(['format' => 'unbound512-venue', 'version' => 2, 'id' => SampleVenueFile::ID, 'patch' => 'povsem drugače']));

        self::assertSame(2, $file->version);
        self::assertSame(SampleVenueFile::ID, $file->externalId);
        self::assertNull($file->heads);
        self::assertNull($file->universes());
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
