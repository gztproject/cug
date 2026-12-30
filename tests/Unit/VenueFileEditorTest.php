<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Patch\HeadChanges;
use App\Patch\InvalidVenueFile;
use App\Patch\PatchHead;
use App\Patch\SimpleHead;
use App\Patch\VenueFileEditor;
use App\Patch\VenueFileReader;
use App\Tests\Support\SampleVenueFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VenueFileEditorTest extends TestCase
{
    /** The rest of the file has to come back as it was, also what this server doesn't know. */
    public function testOnlyWhatWasChangedIsDifferent(): void
    {
        $before = self::decode(SampleVenueFile::json());
        $after = self::decode($this->edit(SampleVenueFile::json(), ['changed' => ['1' => ['name' => 'Par levo', 'address' => 9], '0' => ['universe' => 3, 'number' => null], '2' => ['number' => 8]]]));

        $before['patch']['heads'][1]['name'] = 'Par levo';
        $before['patch']['heads'][1]['address'] = 9;
        $before['patch']['heads'][0]['universe'] = 3;
        unset($before['patch']['heads'][0]['number']);
        $before['patch']['heads'][2]['number'] = 8;
        $before['saved'] = '2026-12-28T10:15:00.000Z';
        self::assertSame($before, $after);
        self::assertSame(1.0, $after['nekaj_novega']['a']);
    }

    /** As the app forgets them: a head that RDM found has a key that outlives it. */
    public function testARemovedHeadLeavesItsGroupsAndMarks(): void
    {
        $file = SampleVenueFile::json(patch: ['groups' => [['id' => 1, 'name' => 'Front', 'members' => ['h1', 'h2', 'r7FF0:00000001']]], 'panTilt' => ['h1' => 3, 'h2' => 1, 'r7FF0:00000001' => 2]]);
        $after = self::decode($this->edit($file, ['removed' => [0, 3]]));

        self::assertSame(['Par 2', 'Par 1'], array_column($after['patch']['heads'], 'name'));
        self::assertSame(['h2', 'r7FF0:00000001'], $after['patch']['groups'][0]['members']);
        self::assertSame(['h2' => 1, 'r7FF0:00000001' => 2], $after['patch']['panTilt']);
    }

    /** {} has to stay an object. The app would refuse a list there, or lose the marks. */
    public function testMarksStayAnObjectWhenTheLastOneGoes(): void
    {
        self::assertStringContainsString('"panTilt":{}', $this->edit(SampleVenueFile::json(), ['removed' => [0]]));
    }

    public function testNewHeads(): void
    {
        $after = self::decode($edited = $this->edit(SampleVenueFile::json(), ['removed' => [3], 'added' => [
            ['type' => 'dimmer', 'name' => 'Dimmer 1', 'universe' => 1, 'address' => 200],
            ['type' => 'dimmer', 'name' => 'Dimmer 2', 'universe' => 1, 'address' => 201, 'number' => 41],
            // The file has this simple type already, so it isn't written twice.
            ['type' => 'rgbw', 'name' => 'Par 3', 'universe' => 1, 'address' => 210],
            // One like the moving light that is in the file, with whatever its type says.
            ['type' => 2, 'name' => 'Žarek desno', 'universe' => 2, 'address' => 489],
        ]]));

        self::assertCount(4, $after['patch']['types']);
        self::assertSame(['name' => 'Dimmer', 'roles' => ['dimmer']], $after['patch']['types'][3]);
        self::assertSame([
            ['id' => 5, 'name' => 'Dimmer 1', 'address' => 200, 'universe' => 1, 'type' => 3],
            ['id' => 6, 'name' => 'Dimmer 2', 'address' => 201, 'universe' => 1, 'number' => 41, 'type' => 3],
            ['id' => 7, 'name' => 'Par 3', 'address' => 210, 'universe' => 1, 'type' => 0],
            ['id' => 8, 'name' => 'Žarek desno', 'address' => 489, 'universe' => 2, 'type' => 2],
        ], \array_slice($after['patch']['heads'], 3));
        self::assertCount(7, new VenueFileReader()->read($edited)->heads ?? []);
    }

    /** The file may have the same one already, with its channels or only their number. */
    public function testATypeOutOfAFixtureFileIsWrittenOnce(): void
    {
        $new = ['name' => 'Nova', 'universe' => 4, 'address' => 1];
        $known = ['brand' => 'Izmislek', 'model' => 'Žarek', 'mode' => 'Mode 1', 'channels' => 24];
        $after = self::decode($this->edit(SampleVenueFile::json(), ['added' => [['type' => $known, ...$new], ['type' => [...$known, 'mode' => 'Mode 2'], ...$new, 'address' => 101], ['type' => [...$known, 'mode' => 'Mode 2'], ...$new, 'address' => 201]]]));

        self::assertCount(4, $after['patch']['types']);
        self::assertSame(['name' => 'Izmislek Žarek', 'lib' => ['source' => 'Your GDTF file', 'brand' => 'Izmislek', 'model' => 'Žarek', 'mode' => 'Mode 2'], 'count' => 24], $after['patch']['types'][3]);
        self::assertSame([2, 3, 3], array_column(\array_slice($after['patch']['heads'], -3), 'type'));

        $lib = ['source' => 'Your GDTF file', 'brand' => 'Izmislek', 'model' => 'Žarek', 'mode' => 'Mode 1'];
        $full = SampleVenueFile::json(patch: ['heads' => [], 'types' => [['name' => 'Izmislek Žarek', 'lib' => $lib, 'channels' => array_fill(0, 24, ['Pan', 0, 0, 0, 0])]]]);
        self::assertCount(1, self::decode($this->edit($full, ['added' => [['type' => $known, ...$new]]]))['patch']['types']);
        self::assertCount(2, self::decode($this->edit($full, ['added' => [['type' => [...$known, 'channels' => 23], ...$new]]]))['patch']['types'], 'Another revision of the file, so another type.');
    }

    public function testEverySimpleTypeCanBeRead(): void
    {
        foreach (SimpleHead::cases() as $type) {
            $heads = new VenueFileReader()->read($this->edit(SampleVenueFile::json(patch: ['heads' => [], 'types' => []]), ['added' => [['type' => $type->value, 'name' => 'Nova', 'universe' => 1, 'address' => 1]]]))->heads;
            self::assertEquals([new PatchHead(null, 'Nova', $type->label(), null, 1, 1, \count($type->roles()), 0, 0)], $heads);
        }
    }

    public function testAPatchOfItsOwnHasAnIdOfItsOwn(): void
    {
        $after = self::decode($this->edit(SampleVenueFile::json(), ['removed' => [0]], str_repeat('Ž', 70)));
        self::assertNotSame(SampleVenueFile::ID, $after['id']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $after['id']);
        self::assertSame(str_repeat('Ž', 60), $after['name']);
    }

    /** The app allows a head that runs out of its universe, so a file may have one. Nobody has to repair it to rename another. */
    public function testAHeadThatRanTooFarBeforeStaysUntilItIsMoved(): void
    {
        $file = SampleVenueFile::json(lastHead: ['address' => 510]);
        self::assertStringContainsString('Preimenovan', $this->edit($file, ['changed' => ['3' => ['name' => 'Preimenovan']]]));
        $this->expectExceptionMessage('patch.editor.too_far');
        $this->edit($file, ['changed' => ['3' => ['address' => 498]]]);
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $reason, array $changes): void
    {
        $this->expectException(InvalidVenueFile::class);
        $this->expectExceptionMessage($reason);
        $this->edit(SampleVenueFile::json(), $changes);
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function refused(): iterable
    {
        $new = ['type' => 'dimmer', 'name' => 'Nova', 'universe' => 1, 'address' => 1];
        yield 'no such head' => ['patch.editor.unreadable', ['changed' => ['4' => ['name' => 'Nova']]]];
        yield 'a place that is none' => ['patch.editor.unreadable', ['changed' => ['prva' => ['name' => 'Nova']]]];
        yield 'no such head to remove' => ['patch.editor.unreadable', ['removed' => [17]]];
        yield 'removed by name' => ['patch.editor.unreadable', ['removed' => ['Par 1']]];
        yield 'an empty name' => ['patch.editor.name', ['changed' => ['1' => ['name' => " \u{0} "]]]];
        yield 'a long name' => ['patch.editor.name', ['changed' => ['1' => ['name' => str_repeat('a', 81)]]]];
        yield 'no name' => ['patch.editor.name', ['changed' => ['1' => ['name' => null]]]];
        yield 'address 0' => ['patch.editor.address', ['changed' => ['1' => ['address' => 0]]]];
        yield 'address 513' => ['patch.editor.address', ['changed' => ['1' => ['address' => 513]]]];
        yield 'address as text' => ['patch.editor.address', ['changed' => ['1' => ['address' => '5']]]];
        yield 'channels past the end' => ['patch.editor.too_far', ['changed' => ['1' => ['address' => 510]]]];
        yield 'new channels past the end' => ['patch.editor.too_far', ['added' => [[...$new, 'type' => 2, 'address' => 490]]]];
        yield 'universe 0' => ['patch.editor.universe', ['changed' => ['1' => ['universe' => 0]]]];
        yield 'universe too high' => ['patch.editor.universe', ['added' => [[...$new, 'universe' => 64000]]]];
        yield 'a number below 0' => ['patch.editor.number', ['changed' => ['1' => ['number' => -1]]]];
        yield 'an unknown simple type' => ['patch.editor.unreadable', ['added' => [[...$new, 'type' => 'laser']]]];
        yield 'a type that is not in the file' => ['patch.refused.damaged_head', ['added' => [[...$new, 'type' => 3]]]];
        $library = ['brand' => 'Izmislek', 'model' => 'Wash', 'mode' => 'Osnovni', 'channels' => 20];
        yield 'a library type without a mode' => ['patch.editor.unreadable', ['added' => [[...$new, 'type' => [...$library, 'mode' => " \n "]]]]];
        yield 'a library type with a long name' => ['patch.editor.unreadable', ['added' => [[...$new, 'type' => [...$library, 'model' => str_repeat('a', 101)]]]]];
        yield 'a library type without channels' => ['patch.editor.unreadable', ['added' => [[...$new, 'type' => [...$library, 'channels' => 0]]]]];
        yield 'a library type with too many channels' => ['patch.editor.unreadable', ['added' => [[...$new, 'type' => [...$library, 'channels' => 513]]]]];
        yield 'a library type past the end' => ['patch.editor.too_far', ['added' => [[...$new, 'type' => $library, 'address' => 494]]]];
        yield 'a new one with a universe and no address' => ['patch.editor.unreadable', ['added' => [['type' => 'dimmer', 'name' => 'Nova', 'universe' => 1]]]];
        yield 'a new one with an address and no universe' => ['patch.editor.unreadable', ['added' => [['type' => 'dimmer', 'name' => 'Nova', 'address' => 1]]]];
        yield 'half a place' => ['patch.editor.place', ['changed' => ['1' => ['x' => 1000]]]];
        yield 'a place with half of it taken away' => ['patch.editor.place', ['changed' => ['1' => ['x' => 1000, 'y' => null]]]];
        yield 'a place that is no whole number' => ['patch.editor.place', ['changed' => ['1' => ['x' => 1000.5, 'y' => 0]]]];
        yield 'a place as text' => ['patch.editor.place', ['changed' => ['1' => ['x' => '1000', 'y' => 0]]]];
        yield 'a place a kilometre away' => ['patch.editor.place', ['added' => [[...$new, 'x' => 0, 'y' => 1_000_001]]]];
        yield 'a height above everything' => ['patch.editor.height', ['changed' => ['1' => ['z' => 100_001]]]];
        yield 'a height as text' => ['patch.editor.height', ['changed' => ['1' => ['z' => 'visoko']]]];
        yield 'a long name of a bar' => ['patch.editor.bar', ['changed' => ['1' => ['bar' => str_repeat('a', 81)]]]];
        yield 'a bar that is no name' => ['patch.editor.unreadable', ['changed' => ['1' => ['bar' => 12]]]];
        yield 'too many' => ['patch.refused.too_many_heads', ['added' => array_fill(0, 4096, $new)]];
        yield 'far too many' => ['patch.editor.unreadable', ['added' => array_fill(0, 4097, $new)]];
        yield 'not a list' => ['patch.editor.unreadable', ['removed' => 'vse']];
    }

    public function testAFileOfANewerVersionIsLeftAlone(): void
    {
        $this->expectExceptionMessage('patch.no_preview');
        $this->edit(SampleVenueFile::json(changes: ['version' => 3]), ['removed' => [0]]);
    }

    public function testWhatAFileSaysAboutPlacesStaysWhenAHeadIsRenamed(): void
    {
        $file = SampleVenueFile::json(changes: ['version' => 2], patch: ['stage' => ['width' => 10000, 'depth' => 8000]], lastHead: ['address' => null, 'x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => 'LX 2']);
        $edited = json_decode($this->edit($file, ['changed' => [3 => ['name' => 'Spot levo']]]), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($edited) && \is_array($edited['patch']) && \is_array($edited['patch']['heads']) && \is_array($edited['patch']['heads'][3]));
        $head = $edited['patch']['heads'][3];

        self::assertSame(2, $edited['version']);
        self::assertSame(['width' => 10000, 'depth' => 8000], $edited['patch']['stage']);
        self::assertSame(['Spot levo', null, -2500, 4000, 6200, 'LX 2'], [$head['name'], $head['address'], $head['x'], $head['y'], $head['z'], $head['bar']]);
    }

    public function testAHeadGetsAPlaceAndTheFileBecomesVersionTwo(): void
    {
        $edited = $this->edit(SampleVenueFile::json(), ['changed' => [1 => ['x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => " Cug\t2 "]]], stage: ['width' => 10000, 'depth' => 8000]);
        $file = self::plot($edited);

        self::assertSame(2, $file['version']);
        self::assertSame(['width' => 10000, 'depth' => 8000], $file['patch']['stage']);
        self::assertSame(['id' => 2, 'name' => 'Par 2', 'address' => 5, 'universe' => 1, 'type' => 0, 'x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => 'Cug 2'], $file['heads'][1]);
        // Whole numbers, written as such: the app reads no 4000.0 as a place.
        self::assertStringContainsString('"x":-2500,"y":4000,"z":6200,"bar":"Cug 2"', $edited);
        self::assertStringContainsString('"stage":{"width":10000,"depth":8000}', $edited);
        self::assertArrayNotHasKey('x', $file['heads'][0]);
        // And it reads back as it was written.
        $head = new VenueFileReader()->read($edited)->heads[1] ?? null;
        self::assertSame([-2500, 4000, 6200, 'Cug 2'], [$head?->x, $head?->y, $head?->z, $head?->bar]);
    }

    public function testOnlyABarOrAHeightIsEnoughForVersionTwoAndNeedsNoStage(): void
    {
        $file = self::plot($this->edit(SampleVenueFile::json(), ['changed' => [1 => ['bar' => 'Cug 2']]], stage: ['width' => 10000, 'depth' => 8000]));
        self::assertSame(2, $file['version']);
        self::assertArrayNotHasKey('stage', $file['patch'], 'The size of the stage is for a file in which a head says where it is.');

        self::assertSame(2, self::plot($this->edit(SampleVenueFile::json(), ['changed' => [1 => ['z' => -1500]]]))['version']);
        self::assertSame(1, self::plot($this->edit(SampleVenueFile::json(), ['changed' => [1 => ['bar' => " \n "]]]))['version'], 'An empty name is no bar.');
    }

    public function testWithoutItsLastPlaceAFileIsVersionOneAgain(): void
    {
        $with = SampleVenueFile::json(changes: ['version' => 2], patch: ['stage' => ['width' => 10000, 'depth' => 8000]], lastHead: ['x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => 'Cug 2']);
        $file = self::plot($this->edit($with, ['changed' => [3 => ['x' => null, 'y' => null, 'z' => null, 'bar' => null]]], stage: ['width' => 10000, 'depth' => 8000]));

        self::assertSame(1, $file['version'], 'So that every released app opens it.');
        self::assertArrayNotHasKey('stage', $file['patch']);
        self::assertSame(['id', 'name', 'address', 'universe', 'number', 'type', 'rdm'], array_keys($file['heads'][3]));

        // A stage that was measured anew is written anew, and one that nobody measured stays as the file has it.
        $moved = ['changed' => [3 => ['x' => 0, 'y' => 4000]]];
        self::assertSame(['width' => 12000, 'depth' => 9000], self::plot($this->edit($with, $moved, stage: ['width' => 12000, 'depth' => 9000]))['patch']['stage']);
        self::assertSame(['width' => 10000, 'depth' => 8000], self::plot($this->edit($with, $moved))['patch']['stage']);
    }

    public function testAFileWithWhatThisServerDoesNotKnowStaysVersionTwo(): void
    {
        $changes = ['changed' => [3 => ['x' => null, 'y' => null]]];
        $place = ['x' => -2500, 'y' => 4000];
        $onHead = self::plot($this->edit(SampleVenueFile::json(changes: ['version' => 2], lastHead: [...$place, 'snop' => 30]), $changes));
        self::assertSame(2, $onHead['version']);
        self::assertSame(30, $onHead['heads'][3]['snop'] ?? null);

        $inPatch = self::plot($this->edit(SampleVenueFile::json(changes: ['version' => 2], patch: ['plasti' => ['zgoraj']], lastHead: $place), $changes));
        self::assertSame(2, $inPatch['version']);
        self::assertSame(['zgoraj'], $inPatch['patch']['plasti'] ?? null);

        // In a file of version 1 nobody promised anything about such a field.
        self::assertSame(1, self::plot($this->edit(SampleVenueFile::json(lastHead: ['snop' => 30]), ['changed' => [1 => ['name' => 'Par desno']]]))['version']);
    }

    /**
     * The example that the app tests against carries what neither side knows: a field on a head and one in
     * the patch. An edit here changes what it was asked to and nothing else, as the app's own does.
     */
    public function testTheExampleOfTheAppComesBackWithAllItCarries(): void
    {
        $before = self::decode(SampleVenueFile::ofTheApp());
        $after = self::decode($edited = $this->edit(SampleVenueFile::ofTheApp(), ['changed' => ['7' => ['name' => 'Plain, renamed']]]));

        $before['patch']['heads'][7]['name'] = 'Plain, renamed';
        $before['saved'] = '2026-12-28T10:15:00.000Z';
        self::assertSame($before, $after);
        self::assertSame(['y' => 180], $after['patch']['heads'][4]['rotation'] ?? null);
        self::assertSame([['name' => 'LX 2', 'from' => [-5000, 4000], 'to' => [5000, 4000]]], self::plot($edited)['patch']['bars'] ?? null);
    }

    /** An app from before version 2 would drop what it doesn't know, so the file may not go back to it. */
    public function testTheExampleOfTheAppStaysVersionTwoWithoutItsPlaces(): void
    {
        $off = ['x' => null, 'y' => null, 'z' => null, 'bar' => null];
        $after = self::plot($this->edit(SampleVenueFile::ofTheApp(), ['changed' => array_fill(0, 7, $off), 'removed' => [8, 9]]));

        self::assertCount(8, $after['heads']);
        foreach ($after['heads'] as $head) {
            self::assertSame([], array_intersect_key($head, $off), (string) json_encode($head));
            self::assertArrayHasKey('address', $head);
        }
        self::assertArrayNotHasKey('stage', $after['patch']);
        self::assertSame(2, $after['version']);
    }

    public function testAHeadCanLoseItsAddressAndGetOneAgain(): void
    {
        $without = self::plot($edited = $this->edit(SampleVenueFile::json(), ['changed' => [1 => ['address' => null]]]));
        self::assertSame(2, $without['version']);
        self::assertSame(['id' => 2, 'name' => 'Par 2', 'type' => 0], $without['heads'][1], 'Not patched, so on no universe either.');
        self::assertNull(new VenueFileReader()->read($edited)->heads[3]->address ?? null, 'The one without an address is the last of them.');

        $again = self::plot($this->edit($edited, ['changed' => [1 => ['address' => 40, 'universe' => 3]]]));
        self::assertSame(1, $again['version']);
        self::assertEquals(['id' => 2, 'name' => 'Par 2', 'type' => 0, 'address' => 40, 'universe' => 3], $again['heads'][1]);

        // A universe that came along with no address is not written.
        self::assertSame(['id' => 2, 'name' => 'Par 2', 'type' => 0], self::plot($this->edit(SampleVenueFile::json(), ['changed' => [1 => ['address' => null, 'universe' => 7]]]))['heads'][1]);
    }

    public function testNewHeadsMayBeOnThePlotBeforeTheyArePatched(): void
    {
        $file = self::plot($this->edit(SampleVenueFile::json(), ['added' => [
            ['type' => 'dimmer', 'name' => 'Kontra', 'number' => 61, 'universe' => null, 'address' => null, 'x' => 0, 'y' => 6500, 'z' => null, 'bar' => 'Cug 6'],
            ['type' => 0, 'name' => 'Par 3', 'universe' => 1, 'address' => 9, 'x' => null, 'y' => null, 'z' => null, 'bar' => null],
        ]], stage: ['width' => 10000, 'depth' => 8000]));

        self::assertSame(2, $file['version']);
        self::assertSame(['id' => 5, 'name' => 'Kontra', 'number' => 61, 'type' => 3, 'x' => 0, 'y' => 6500, 'bar' => 'Cug 6'], $file['heads'][4]);
        self::assertSame(['id' => 6, 'name' => 'Par 3', 'address' => 9, 'universe' => 1, 'type' => 0], $file['heads'][5]);
        self::assertSame(['width' => 10000, 'depth' => 8000], $file['patch']['stage']);
    }

    public function testWhatMakesAPlotIsKnownBeforeTheFileIsTouched(): void
    {
        $changes = static fn (array $changes): HeadChanges => HeadChanges::fromJson((string) json_encode($changes));
        $new = ['type' => 'dimmer', 'name' => 'Nova'];

        self::assertFalse($changes(['changed' => [1 => ['name' => 'Par desno', 'address' => 7]], 'removed' => [0], 'added' => [[...$new, 'universe' => 1, 'address' => 9, 'x' => null, 'y' => null, 'bar' => null]]])->makesAPlot());
        // Taking a place away makes none, so that works wherever a file can be changed.
        self::assertFalse($changes(['changed' => [1 => ['x' => null, 'y' => null, 'z' => null, 'bar' => '']]])->makesAPlot());
        self::assertTrue($changes(['changed' => [1 => ['x' => 0, 'y' => 0]]])->makesAPlot(), 'The middle of the front edge is a place.');
        self::assertTrue($changes(['changed' => [1 => ['z' => 0]]])->makesAPlot());
        self::assertTrue($changes(['changed' => [1 => ['bar' => 'Cug 2']]])->makesAPlot());
        self::assertTrue($changes(['changed' => [1 => ['address' => null]]])->makesAPlot());
        self::assertTrue($changes(['added' => [$new]])->makesAPlot());
        self::assertTrue($changes(['added' => [[...$new, 'universe' => 1, 'address' => 9, 'bar' => 'Cug 2']]])->makesAPlot());
    }

    /**
     * @param array<string, mixed>           $changes
     * @param ?array{width: int, depth: int} $stage
     */
    private function edit(string $file, array $changes, ?string $separate = null, ?array $stage = null): string
    {
        return new VenueFileEditor(new VenueFileReader())->edit($file, HeadChanges::fromJson((string) json_encode($changes)), new \DateTimeImmutable('2026-12-28 11:15', new \DateTimeZone('Europe/Ljubljana')), $separate, $stage);
    }

    /**
     * @return array{version: int, patch: array<string, mixed>, heads: list<array<string, mixed>>}
     */
    private static function plot(string $json): array
    {
        $file = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($file) && \is_int($file['version']) && \is_array($file['patch']) && \is_array($file['patch']['heads']));
        /** @var list<array<string, mixed>> $heads */
        $heads = $file['patch']['heads'];
        /** @var array<string, mixed> $patch */
        $patch = $file['patch'];

        return ['version' => $file['version'], 'patch' => $patch, 'heads' => $heads];
    }

    /** @return array{id: string, name: string, saved: string, patch: array{types: list<array<string, mixed>>, heads: list<array<string, mixed>>, groups: list<array<string, mixed>>, panTilt: array<string, int>}, nekaj_novega: array<string, mixed>} */
    private static function decode(string $json): array
    {
        /** @var array{id: string, name: string, saved: string, patch: array{types: list<array<string, mixed>>, heads: list<array<string, mixed>>, groups: list<array<string, mixed>>, panTilt: array<string, int>}, nekaj_novega: array<string, mixed>} $file */
        $file = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return $file;
    }
}
