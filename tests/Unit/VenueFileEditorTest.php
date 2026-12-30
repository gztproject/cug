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
        yield 'a new one without an address' => ['patch.editor.unreadable', ['added' => [['type' => 'dimmer', 'name' => 'Nova', 'universe' => 1]]]];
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

    /** @param array<string, mixed> $changes */
    private function edit(string $file, array $changes, ?string $separate = null): string
    {
        return new VenueFileEditor(new VenueFileReader())->edit($file, HeadChanges::fromJson((string) json_encode($changes)), new \DateTimeImmutable('2026-12-28 11:15', new \DateTimeZone('Europe/Ljubljana')), $separate);
    }

    /** @return array{id: string, name: string, saved: string, patch: array{types: list<array<string, mixed>>, heads: list<array<string, mixed>>, groups: list<array<string, mixed>>, panTilt: array<string, int>}, nekaj_novega: array<string, mixed>} */
    private static function decode(string $json): array
    {
        /** @var array{id: string, name: string, saved: string, patch: array{types: list<array<string, mixed>>, heads: list<array<string, mixed>>, groups: list<array<string, mixed>>, panTilt: array<string, int>}, nekaj_novega: array<string, mixed>} $file */
        $file = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return $file;
    }
}
