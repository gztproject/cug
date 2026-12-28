<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Cues\CueChecks;
use App\Cues\CuePresenter;
use App\Cues\CueWarning;
use App\Cues\InvalidShowFile;
use App\Cues\ShowComparer;
use App\Cues\ShowFile;
use App\Cues\ShowFileReader;
use App\Tests\Support\SampleShows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

final class ShowFileTest extends TestCase
{
    public function testReadsWhatTheProgramSaved(): void
    {
        $show = self::read(SampleShows::theatre());
        self::assertSame('0.6.5', $show->version);
        self::assertFalse($show->isCart);
        self::assertSame(['Dež', 'Dež ven', 'Grom', 'Luč ugasne', 'V prazno'], array_column($show->cues, 'name'));

        [$rain, $stop, $thunder, $light, $nothing] = $show->cues;
        self::assertSame("Ko **Ana** odpre okno.\n*Počasi.*", $rain->text);
        self::assertSame('#2f6f4f', $rain->colour);
        self::assertSame([133000, 4.0, 2.5], [$rain->duration, $rain->fadeIn, $rain->fadeOut]);
        self::assertNotNull($rain->audio);
        self::assertSame(['Zvok/Dež.wav', true, -6.0, -1], [$rain->audio->path, $rain->audio->isInside, $rain->audio->volume, $rain->audio->loop]);
        self::assertSame([1, 'FadeOutStop', null], [$stop->targets[0]->position, $stop->targets[0]->action, $stop->targets[0]->when]);
        self::assertNotNull($thunder->audio);
        self::assertSame(['/home/tehnik/Prenosi/Grom blizu.wav', false, 'Grom blizu.wav', 0.0], [$thunder->audio->path, $thunder->audio->isInside, $thunder->audio->name(), $thunder->audio->volume]);
        self::assertSame([[1, 'Start', 'Stopped'], [null, 'Stop', 'Stopped']], array_map(static fn ($target): array => [$target->position, $target->action, $target->when], $thunder->targets));
        self::assertSame('luci --vse 0', $light->detail);
        self::assertNull($nothing->targets[0]->position);
    }

    public function testOrdersByTheIndexAndNotByTheFile(): void
    {
        $show = self::read(SampleShows::show(['index' => 2, 'name' => 'tretji'], ['index' => 0, 'name' => 'prvi'], ['index' => 1, 'name' => 'drugi'], ['index' => null, 'name' => 'brez mesta']));
        self::assertSame(['prvi', 'drugi', 'tretji', 'brez mesta'], array_column($show->cues, 'name'));
        self::assertSame([1, 2, 3, 4], array_column($show->cues, 'position'));
    }

    #[TestWith(['Zvok/a.wav', true])]
    #[TestWith(['Zvok\\a.wav', true])]
    #[TestWith(['../Drugo/a.wav', false])]
    #[TestWith(['Zvok/../../a.wav', false])]
    #[TestWith(['/srv/a.wav', false])]
    #[TestWith(['file:///srv/a.wav', false])]
    #[TestWith(['C:\\Zvok\\a.wav', false])]
    #[TestWith(['https://example.org/a.wav', false])]
    public function testKnowsWhetherARecordingComesAlongWithTheFolder(string $uri, bool $inside): void
    {
        $audio = self::read(SampleShows::show(SampleShows::sound($uri)))->cues[0]->audio;
        self::assertNotNull($audio);
        self::assertSame($inside, $audio->isInside);
        self::assertSame('a.wav', $audio->name());
    }

    /** @param list<mixed> $cues */
    #[DataProvider('nonsense')]
    public function testNonsenseInACueIsTakenAsTheDefault(array $cues): void
    {
        $show = self::read(json_encode(['cues' => $cues, 'session' => []], \JSON_THROW_ON_ERROR));
        foreach ($show->cues as $cue) {
            self::assertSame(['', 0.0, 0, 'DoNothing', null], [$cue->name, $cue->preWait, $cue->duration, $cue->next, $cue->colour]);
        }
        self::assertLessThan(10, \count(CueChecks::of($show)));
        new CuePresenter(new IdentityTranslator())->facts($show->cues[0], $show);
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function nonsense(): iterable
    {
        yield 'nothing' => [[[]]];
        yield 'wrong types' => [[['_type_' => [], 'id' => 7, 'index' => 'x', 'name' => ['a'], 'description' => 1, 'stylesheet' => false, 'duration' => 'long', 'pre_wait' => [], 'next_action' => 5, 'triggers' => 'x', 'media' => ['elements' => 'x', 'loop' => []]]]];
        yield 'below nothing' => [[['index' => -5, 'duration' => -1, 'pre_wait' => -2.5, 'media' => ['elements' => ['UriInput' => ['uri' => 3], 'Volume' => ['volume' => -1]]]]]];
        yield 'targets' => [[['_type_' => 'CollectionCue', 'targets' => [1, [], ['a'], ['a', 2], ['a', 'b', 'c']], 'triggers' => ['Started' => ['x' => 1], 'Ended' => 4]]]];
        yield 'far away' => [[['_type_' => 'IndexActionCue', 'target_index' => \PHP_INT_MAX], ['_type_' => 'IndexActionCue', 'target_index' => 1.0E+300, 'relative' => false]]];
        yield 'a background that is no colour' => [[['stylesheet' => 'background:url(https://example.org/x);color:#fff']]];
    }

    public function testControlCharactersDontReachThePage(): void
    {
        $cue = self::read(SampleShows::show(['name' => "Dež\0\x1b[2J", 'description' => "a\r\nb\x07"]))->cues[0];
        self::assertSame(['Dež[2J', "a\nb"], [$cue->name, $cue->text]);
    }

    #[DataProvider('refused')]
    public function testRefusesWhatIsNoShow(string $bytes, string $reason): void
    {
        $this->expectExceptionObject(new InvalidShowFile($reason));
        self::read($bytes);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'empty' => ['', 'cue.refused.not_a_show'];
        yield 'no JSON' => ['RIFF....WAVE', 'cue.refused.not_a_show'];
        yield 'a list' => ['[]', 'cue.refused.not_a_show'];
        yield 'another file' => ['{"cues": []}', 'cue.refused.not_a_show'];
        yield 'too deep' => [str_repeat('[', 5000).str_repeat(']', 5000), 'cue.refused.not_a_show'];
        yield 'too many lists' => ['{"session": {}, "cues": ['.str_repeat('[],', 200_001).'[]]}', 'cue.refused.too_large'];
        yield 'too many cues' => ['{"session": {}, "cues": ['.str_repeat('{},', 2000).'{}]}', 'cue.refused.too_large'];
        yield 'too long' => ['{"session": {}, "cues": []'.str_repeat(' ', ShowFileReader::MAX_BYTES).'}', 'cue.refused.too_large'];
    }

    public function testWarnsAboutWhatGoesWrongQuietly(): void
    {
        self::assertSame([
            '3 cue.check.no_trigger_target',
            '3 cue.check.outside',
            '4 cue.check.command',
            '5 cue.check.no_target',
            '5 cue.check.no_next',
        ], self::warnings(self::read(SampleShows::theatre())));

        self::assertSame(['1 cue.check.never_ends', '2 cue.check.no_audio', '3 cue.check.no_fade'], self::warnings(self::read(SampleShows::show(
            ['next_action' => 'TriggerAfterEnd', ...SampleShows::sound('a.wav', more: ['loop' => -1])],
            SampleShows::sound(''),
            ['_type_' => 'IndexActionCue', 'relative' => false, 'target_index' => 0, 'action' => 'FadeOutStop'],
        ))));
    }

    public function testComparesTwoVersions(): void
    {
        $sound = SampleShows::sound('a.wav');
        $older = self::read(SampleShows::show(['id' => 'a', 'name' => 'A', ...$sound], ['id' => 'b', 'name' => 'B'], ['id' => 'c', 'name' => 'C'], ['id' => 'd', 'name' => 'D'], ['id' => 'e', 'name' => 'E']));
        $newer = self::read(SampleShows::show(['id' => 'e', 'name' => 'E'], ['id' => 'a', 'name' => 'A2', 'fadeout_duration' => 3, ...$sound], ['id' => 'x', 'name' => 'X'], ['id' => 'c', 'name' => 'C'], ['id' => 'd', 'name' => 'D']));
        $comparer = new ShowComparer(new CuePresenter(new IdentityTranslator()));

        $differences = $comparer->compare($older, $newer);
        // C and D moved up by one only because others came and went, so they aren't listed.
        self::assertSame([['E', 'moved'], ['A2', 'changed'], ['X', 'new'], ['B', 'gone']], array_map(static fn ($difference): array => [$difference->cue->name, $difference->what], $differences));
        self::assertSame(['cue.position' => ['before' => '5', 'after' => '1']], $differences[0]->facts);
        self::assertSame(['cue.name', 'cue.fade_out'], array_keys($differences[1]->facts));
        self::assertSame(['before' => 'A', 'after' => 'A2'], $differences[1]->facts['cue.name']);
        self::assertSame([], $comparer->compare($newer, $newer));
    }

    private static function read(string $bytes): ShowFile
    {
        return new ShowFileReader()->read($bytes);
    }

    /** @return list<string> */
    private static function warnings(ShowFile $show): array
    {
        return array_map(static fn (CueWarning $warning): string => $warning->cue->position.' '.$warning->message, CueChecks::of($show));
    }
}
