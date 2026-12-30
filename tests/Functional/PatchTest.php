<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Patch\PatchManager;
use App\Stage\Bar;
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleVenueFile;
use Symfony\Component\DomCrawler\Crawler;

final class PatchTest extends AppTestCase
{
    private User $editor;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true);
        $this->signIn($this->editor);
    }

    public function testAPublishedFileShowsItsHeadsAndComesBackByteForByte(): void
    {
        $contents = "\n ".SampleVenueFile::json()." \n";
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        self::assertSelectorNotExists('[name="patch[space]"]', 'With one space there is nothing to choose.');
        $this->submit('patch', ['note' => 'Po zimski prenovi'], ['file' => SampleVenueFile::upload($contents)]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        self::assertSelectorTextSame('h1', 'Hišni rig');
        self::assertSelectorTextContains('.lead', '4 naprave, univerzi 1, 2');
        self::assertSelectorTextContains('main', 'Po zimski prenovi');
        self::assertSelectorTextContains('.as-typed', 'Stikalo za zavese je levo.');
        $rows = $page->filter('.heads tbody tr')->each(static fn ($row): string => (string) preg_replace('/\s+/', ' ', trim($row->text())));
        self::assertSame([
            '7 Par 1 RGBW 1 1 4',
            'Par 2 RGBW 1 5 4',
            '11 Spot <b>1</b> Izmislek Spot 300, Razširjeni 1 33 16',
            '21 Žarek levo Izmislek Žarek, Mode 1 2 101 24',
        ], $rows);

        $this->client->click($page->filter('a.button-primary')->link());
        self::assertSame($contents, $this->client->getInternalResponse()->getContent());
        $headers = $this->client->getResponse()->headers;
        self::assertSame('application/octet-stream', $headers->get('Content-Type'));
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertStringContainsString("filename*=utf-8''Hi%C5%A1ni%20rig.u512venue", (string) $headers->get('Content-Disposition'));

        $patch = $this->em()->getRepository(Patch::class)->findOneBy([]);
        self::assertSame(SampleVenueFile::ID, $patch?->getExternalId());
        $this->get('/venues/'.$this->venue->getId());
        self::assertSelectorTextContains('#patches', 'Hišni rig');
        $this->get('/search?q=hisni');
        self::assertSelectorTextContains('main', 'Hišni rig');
    }

    public function testPublishingAgainKeepsTheOlderRevision(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $second = SampleVenueFile::json(patch: ['heads' => []]);
        $this->get('/patches/'.$patch->getId());
        $this->submit('patch_revision', ['note' => 'Vse sneto'], ['file' => SampleVenueFile::upload($second)]);
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.lead', '0 naprav');
        self::assertSelectorTextContains('main', 'V tem patchu ni naprav.');
        self::assertSelectorTextContains('ol.rows', 'Vse sneto');
        $this->get('/patches/'.$patch->getId().'/revisions/1');
        self::assertSelectorTextContains('.notice', 'To je različica 1. Najnovejša je 2.');
        self::assertSelectorTextContains('.heads', 'Par 1');
        self::assertSelectorNotExists('form[name="patch_revision"]');
        $this->get('/patches/'.$patch->getId().'/revisions/1/file');
        self::assertSame(SampleVenueFile::json(), $this->client->getInternalResponse()->getContent());
        $this->get('/patches/'.$patch->getId().'/revisions/3');
        self::assertResponseStatusCodeSame(404);
    }

    public function testWhatChangedBetweenTwoVersions(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $hidden = $this->patch($this->venue, $this->editor, 'sever', false, 'Skriti');
        $outside = $this->user('zunaj', ['jug' => CrewRole::Editor]);
        $this->get('/patches/'.$patch->getId());
        self::assertSelectorNotExists('a[href$="/changes"]', 'Nothing to compare with one version.');
        $this->get('/patches/'.$patch->getId().'/changes');
        self::assertSelectorTextContains('main .empty', 'To je ena in ista različica.');

        // The second: one head moved and renamed, one gone, one new. The third: the same again.
        $heads = [
            ['id' => 1, 'name' => 'Žarek desno', 'address' => 201, 'universe' => 2, 'number' => 21, 'type' => 2],
            ['id' => 3, 'name' => 'Par 1', 'address' => 1, 'universe' => 1, 'number' => 7, 'type' => 0],
            ['id' => 4, 'name' => 'Spot <b>1</b>', 'address' => 33, 'universe' => 1, 'number' => 11, 'type' => 1],
            ['id' => 5, 'name' => 'Par 3', 'address' => 9, 'universe' => 1, 'number' => 9, 'type' => 0],
        ];
        foreach ([$heads, [...$heads, ['id' => 6, 'name' => 'Par 4', 'address' => 13, 'universe' => 1, 'type' => 0]]] as $version) {
            $this->get('/patches/'.$patch->getId());
            $this->submit('patch_revision', [], ['file' => SampleVenueFile::upload(SampleVenueFile::json(patch: ['heads' => $version]))]);
            self::assertResponseStatusCodeSame(303);
        }

        $page = $this->get('/patches/'.$patch->getId());
        $page = $this->client->click($page->filter('a[href$="/changes"]')->link());
        self::assertSame('Kaj se je spremenilo', $page->filter('h1')->text());
        self::assertSame(['2', '3'], $page->filter('select option[selected]')->each(static fn ($option): string => (string) $option->attr('value')), 'The newest and the one before it.');
        self::assertSame('1 sprememba', $page->filter('main h2')->text());
        self::assertSame('Par 4 nova', $page->filter('.cues li h3')->text());
        self::assertStringContainsString('na 1.13, 4 kanali', $page->filter('.cues li')->text());

        $page = $this->get('/patches/'.$patch->getId().'/revisions/1');
        $page = $this->client->click($page->filter('.notice a[href*="/changes"]')->link());
        self::assertSame(['1', '3'], $page->filter('select option[selected]')->each(static fn ($option): string => (string) $option->attr('value')));
        self::assertSame('4 spremembe', $page->filter('main h2')->text());
        $changes = $page->filter('.cues li')->each(static fn ($item): string => $item->filter('h3')->text());
        self::assertSame(['Par 3 nova', 'Par 4 nova', 'Žarek desno spremenjena', 'Par 2 odstranjena'], $changes, 'As the table of the newer version has them, and then what is gone.');
        $moved = $page->filter('.cues li')->eq(2);
        self::assertSame('21', $moved->filter('.cue-number')->text());
        self::assertSame(['Žarek levo', 'Žarek desno', '2.101', '2.201'], $moved->filter('del, ins')->each(static fn ($part): string => $part->text()));
        self::assertStringNotContainsString('<b>', $page->filter('main')->text(), 'The spot lost only what this site does not show.');

        $this->get('/patches/'.$patch->getId().'/changes?from=3&to=3');
        self::assertSelectorTextContains('main .empty', 'To je ena in ista različica.');
        $this->get('/patches/'.$patch->getId().'/changes?from=1&to=9');
        self::assertResponseStatusCodeSame(404);

        // Not for whoever can't see the patch.
        $this->signIn($outside);
        $this->get('/patches/'.$hidden->getId().'/changes');
        self::assertResponseStatusCodeSame(404);
    }

    /** The page was opened before somebody else published. Nothing is overwritten or stored until they have seen that. */
    public function testPublishingFromAnOutdatedPageIsHeldBack(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $form = $this->get('/patches/'.$patch->getId())->filter('form[name="patch_revision"]')->form();
        $this->get('/patches/'.$patch->getId());
        $this->submit('patch_revision', [], ['file' => SampleVenueFile::upload(SampleVenueFile::json(lastHead: ['name' => 'Prvi je bil hitrejši']))]);
        self::assertResponseStatusCodeSame(303);

        $mine = SampleVenueFile::json(lastHead: ['name' => 'Moja sprememba']);
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['patch_revision' => ['file' => SampleVenueFile::upload($mine)]]);
        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextContains('[role="alert"]', 'Medtem je bila objavljena različica 2 (Nina)');
        self::assertSelectorTextContains('.heads', 'Prvi je bil hitrejši');
        self::assertSame(2, $this->rows('patch_revision'));

        // Having seen it, they may go on.
        $this->submit('patch_revision', [], ['file' => SampleVenueFile::upload($mine)]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(3, $this->rows('patch_revision'));
    }

    public function testTheSameFileAgainMakesNoNewRevision(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $this->get('/patches/'.$patch->getId());
        $this->submit('patch_revision', [], ['file' => SampleVenueFile::upload(SampleVenueFile::json())]);
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();

        self::assertSelectorTextContains('body', 'Ta datoteka je enaka najnovejši različici');
        self::assertSame(1, $this->rows('patch_revision'));
    }

    public function testAWrongFileIsRefusedAndNothingIsKept(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $files = iterator_count(static::getContainer()->get(FileStorage::class)->keys());
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', [], ['file' => SampleFiles::upload('nacrt.u512venue', SampleFiles::pdf())]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'To ni datoteka prizorišča iz aplikacije Unbound 512.');
        $this->submit('patch', [], ['file' => SampleVenueFile::upload(SampleVenueFile::json(lastHead: ['address' => 600]))]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', '4. naprave v njej ni mogoče prebrati');
        $this->submit('patch', []);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Izberi datoteko.');

        $this->get('/patches/'.$patch->getId());
        $this->submit('patch_revision', [], ['file' => SampleVenueFile::upload(SampleVenueFile::json('Drug oder', ['id' => 'fedcba9876543210']))]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'V datoteki je drug patch (Drug oder)');
        self::assertSelectorExists('#publish details[open]', 'The form is folded away, but not with a message in it.');
        self::assertCount(0, $this->get('/patches/'.$patch->getId())->filter('#publish details[open]'));

        self::assertSame(1, $this->rows('patch_revision'));
        self::assertSame($files, iterator_count(static::getContainer()->get(FileStorage::class)->keys()));
    }

    public function testAHeadWithoutAnAddressIsListedLastAndSaysSo(): void
    {
        $contents = SampleVenueFile::json(changes: ['version' => 2], lastHead: ['address' => null, 'x' => -2500, 'y' => 4000, 'bar' => 'LX 2']);
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', ['name' => 'Z načrtom'], ['file' => SampleVenueFile::upload($contents)]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        $rows = $page->filter('.heads:not(.hang-table) tbody tr');
        self::assertCount(4, $rows);
        self::assertStringContainsString('Spot <b>1</b>', $rows->last()->text());
        self::assertStringContainsString('še brez naslova', $rows->last()->text());
        self::assertStringNotContainsString('še brez naslova', $rows->first()->text());
        // It counts in no universe: the other three are on two.
        self::assertSelectorTextContains('main', '4 naprave');
        $this->client->click($page->filter('a.button-primary')->link());
        self::assertSame($contents, $this->client->getInternalResponse()->getContent(), 'The file comes back as it was.');
    }

    public function testAPatchWithPlacesHasAPlot(): void
    {
        $plain = $this->patch($this->venue, $this->editor, 'sever', true, 'Brez načrta');
        $space = $this->venue->getActiveSpaces()[0];
        $space->setStageWidth('10')->setStageDepth('8')->setBars([
            Bar::fromArray(['name' => 'Cug 2', 'kind' => 'fly_bar', 'distance' => 4000, 'height' => 6200]),
            Bar::fromArray(['name' => 'Stolp', 'kind' => 'boom', 'distance' => 2000, 'offset' => -5500]),
        ]);
        $this->em()->flush();
        // One head on a fly bar, one on a boom, one on the floor without a bar, and one that only names its bar.
        $heads = [
            ['id' => 1, 'name' => 'Žarek levo', 'number' => 21, 'type' => 2, 'x' => -2500, 'y' => 4000, 'bar' => 'cug 2'],
            ['id' => 2, 'name' => 'Par 2', 'address' => 5, 'universe' => 1, 'type' => 0, 'x' => -5500, 'y' => 2000, 'z' => 1500, 'bar' => 'Stolp'],
            ['id' => 3, 'name' => 'Par 1', 'address' => 1, 'universe' => 1, 'number' => 7, 'type' => 0, 'x' => 0, 'y' => 6000, 'z' => 0],
            ['id' => 4, 'name' => 'Spot <b>1</b>', 'address' => 33, 'universe' => 1, 'number' => 11, 'type' => 1, 'bar' => 'Cug 2'],
        ];
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', ['name' => 'Z načrtom'], ['file' => SampleVenueFile::upload(SampleVenueFile::json(changes: ['version' => 2], patch: ['heads' => $heads, 'groups' => []]))]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        self::assertSelectorTextContains('#plot h2', 'Načrt luči');
        // In the order of the list of heads: by address, and the one without an address last.
        self::assertSame(['plot-mark is-floor', 'plot-mark is-floor', 'plot-mark is-flown is-unpatched'], $page->filter('#plot svg .plot-mark')->each(static fn (Crawler $mark): ?string => $mark->attr('class')));
        self::assertSame('21 Žarek levo še brez naslova', $page->filter('#plot svg .plot-mark title')->last()->text());
        self::assertCount(2, $page->filter('#plot svg .plan-bar'));
        self::assertCount(3, $page->filter('#plot .plot-sheets input[type=radio]'));
        self::assertSelectorTextContains('#plot', '1 naprava ima vpisano cev, ne pa mesta na njej');
        // Bar by bar as the space has them, from the audience to the back wall. A mark leads to its row.
        $groups = $page->filter('#plot .hang-group');
        self::assertSame(['Stolp stolp, od roba 2 m', 'Cug 2 cug, od roba 4 m, višina 6,2 m', 'Brez cevi'], $groups->filter('h3')->each(static fn (Crawler $title): string => $title->text()));
        $row = $page->filter((string) $page->filter('#plot svg .plot-mark')->last()->attr('href'));
        self::assertSame('21 Žarek levo Izmislek Žarek, Mode 1 še brez naslova 2,5 m levo 6,2 m', $row->text());
        // The one that only names its bar is on the list of that bar, after the one with a place.
        self::assertStringContainsString('Spot <b>1</b>', $groups->eq(1)->filter('tbody tr')->last()->text());
        // Without a bar the list says how far from the edge the head is.
        self::assertSame('7 Par 1 RGBW 1.1 na sredini 6 m 0 m', $groups->last()->filter('tbody tr')->text());

        // A patch without places is as it was.
        self::assertCount(0, $this->get('/patches/'.$plain->getId())->filter('#plot'));
    }

    /** The file that the Unbound 512 app tests against, taken as a phone would send it. */
    public function testTheExampleOfTheAppIsTakenAndDrawn(): void
    {
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', [], ['file' => SampleVenueFile::upload(SampleVenueFile::ofTheApp(), 'Example, version 2.u512venue')]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'Example, version 2');
        // Nobody measured this space, so the stage is the one in the file. Two heads share a place on the boom.
        self::assertCount(7, $page->filter('#plot svg .plot-mark'));
        // Of the two heads without an address, one has a place.
        self::assertCount(1, $page->filter('#plot svg .plot-mark.is-unpatched'));
        // The bars are only names here, so they come by name, and the heads on nothing after them.
        self::assertSame(['Boom L te cevi prostor nima vpisane', 'FOH te cevi prostor nima vpisane', 'LX 2 te cevi prostor nima vpisane', 'Brez cevi'], $page->filter('#plot .hang-group h3')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame(10, $this->db()->fetchOne('SELECT head_count FROM patch_revision ORDER BY id DESC LIMIT 1'));
    }

    public function testAHeadThatMovedIsAChangeBetweenVersions(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true, contents: SampleVenueFile::json(changes: ['version' => 2], lastHead: ['x' => -2500, 'y' => 4000, 'z' => 6200, 'bar' => 'Cug 2']));
        $manager = static::getContainer()->get(PatchManager::class);
        $file = SampleVenueFile::upload(SampleVenueFile::json(changes: ['version' => 2], lastHead: ['x' => 1250, 'y' => 4000, 'bar' => 'Cug 3']));
        $manager->publish($patch, $file, $manager->inspect($file), 1);

        $page = $this->get('/patches/'.$patch->getId().'/changes');
        self::assertSelectorTextContains('main h2', '1 sprememba');
        self::assertSame(
            ['Cev' => 'Cug 2Cug 3', 'Od sredine' => '−2,5 m1,25 m', 'Višina' => '6,2 m'],
            array_combine($page->filter('.cue-changes dt')->each(static fn (Crawler $label): string => $label->text()), $page->filter('.cue-changes dd')->each(static fn (Crawler $fact): string => $fact->text())),
        );
    }

    public function testAFileOfANewerVersionIsKeptWithoutAPreview(): void
    {
        $contents = SampleVenueFile::json(changes: ['version' => 3, 'patch' => 'drugače']);
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', ['name' => 'Iz prihodnosti'], ['file' => SampleVenueFile::upload($contents)]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        self::assertSelectorTextContains('main', 'Datoteka je iz novejše aplikacije (oblika 3)');
        self::assertCount(0, $page->filter('.heads'));
        $this->get('/venues/'.$this->venue->getId());
        self::assertSelectorTextContains('#patches', 'Iz prihodnosti');
        $this->client->click($page->filter('a.button-primary')->link());
        self::assertSame($contents, $this->client->getInternalResponse()->getContent());
    }

    public function testAPatchBelongsToOneOfSeveralSpaces(): void
    {
        $studio = new Space($this->venue)->setName('Mali oder');
        $this->em()->persist($studio);
        $this->em()->flush();
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', ['space' => $studio->getId()->toRfc4122()], ['file' => SampleVenueFile::upload(SampleVenueFile::json())]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.lead', 'Mali oder, 4 naprave');
        self::assertSame(['Mali oder'], $this->column('SELECT s.name FROM patch p JOIN space s ON s.id = p.space_id'));
    }

    public function testACrewKeepsItsPatchAtASharedVenueToItself(): void
    {
        $shared = $this->patch($this->venue, $this->editor, 'sever', true, 'Rig za vse');
        $closed = $this->patch($this->venue, $this->editor, 'sever', false, 'Rig naše turneje');
        $hidden = $this->patch($this->venue($this->editor, 'sever', false), $this->editor, 'sever', true, 'Rig na skritem odru');
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        $page = $this->get('/venues/'.$this->venue->getId())->filter('#patches')->text();
        self::assertStringContainsString('Rig za vse', $page);
        self::assertStringNotContainsString('turneje', $page);
        $found = $this->get('/search?q=rig')->filter('main')->text();
        self::assertStringContainsString('Rig za vse', $found);
        self::assertStringNotContainsString('turneje', $found);
        self::assertStringNotContainsString('skritem', $found);
        foreach (['', '/revisions/1', '/revisions/1/file'] as $path) {
            $this->get('/patches/'.$shared->getId().$path);
            self::assertResponseIsSuccessful($path);
            foreach ([$closed, $hidden] as $patch) {
                $this->get('/patches/'.$patch->getId().$path);
                self::assertResponseStatusCodeSame(404, $path);
            }
        }
        $this->get('/patches/'.$shared->getId());
        self::assertSelectorNotExists('form[name="patch_revision"]');
    }

    /** Otherwise the other crew would lose sight of its own patch. */
    public function testAVenueStaysSharedWhileAnotherCrewKeepsAPatchThere(): void
    {
        $guest = $this->user('tine', ['jug' => CrewRole::Editor]);
        $this->patch($this->venue, $guest, 'jug', false);

        $this->get('/venues/'.$this->venue->getId().'/edit');
        $this->submitWithout('venue', 'scope', 'everyone');

        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->again($this->venue)->isVisibleToEveryone());
    }

    public function testAPerformanceNotesThePatchItUsed(): void
    {
        $elsewhere = $this->venue($this->editor, 'sever', true, 'Drugi dom');
        $patch = $this->patch($this->venue, $this->editor, 'sever', false);
        $other = $this->patch($elsewhere, $this->editor, 'sever', false, 'Rig drugje');
        $performance = $this->performance($this->show($this->editor, 'sever', true), $this->venue);
        $revision = $patch->getLatestRevision()->getId()->toRfc4122();
        $path = '/performances/'.$performance->getId();

        $page = $this->get($path.'/edit');
        self::assertCount(2, $page->filter('[name="performance[patchRevision]"] option[data-space]'));
        $this->submit('performance', ['patchRevision' => $other->getLatestRevision()->getId()->toRfc4122()]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Ta patch ni s tega prizorišča.');
        $this->get($path.'/edit');
        $this->submit('performance', ['patchRevision' => $revision]);
        self::assertResponseStatusCodeSame(303);

        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Uporabljeni patch');
        self::assertSelectorTextContains('main', 'Hišni rig');
        $this->get('/patches/'.$patch->getId());
        self::assertSelectorTextContains('main', 'Izmišljena predstava');

        // Others see the performance, but nothing of the patch that the crew keeps to itself.
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));
        $seen = $this->get($path)->filter('main')->text();
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Hišni rig', $seen);
    }

    /** Somebody who can't see the patch can still correct the date, and doesn't wipe the patch by doing so. */
    public function testAHiddenPatchStaysWithAPerformanceThatSomebodyElseEdits(): void
    {
        $colleague = $this->user('kaja', ['sever' => CrewRole::Editor]);
        $elsewhere = $this->venue($this->editor, 'sever', true, 'Drugi dom');
        $mine = $this->patch($this->venue, $colleague, null, false, 'Samo Kajin');
        $performance = $this->performance($this->show($this->editor, 'sever', true), $this->venue);
        $performance->setPatchRevision($mine->getLatestRevision());
        $this->em()->flush();

        $page = $this->get('/performances/'.$performance->getId().'/edit');
        self::assertStringNotContainsString('Kajin', $page->html());
        $this->submit('performance', ['notes' => 'Popravljeno']);
        self::assertResponseStatusCodeSame(303);
        self::assertNotNull($this->again($performance)->getPatchRevision());

        // Moved to another venue, it can't have been that patch.
        $this->get('/performances/'.$performance->getId().'/edit');
        $this->submit('performance', ['space' => $elsewhere->getActiveSpaces()[0]->getId()->toRfc4122()]);
        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->again($performance)->getPatchRevision());
    }

    public function testDeletingRemovesTheFilesAndKeepsThePerformance(): void
    {
        $storage = static::getContainer()->get(FileStorage::class);
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $kept = $this->patch($this->venue, $this->editor, 'sever', true, 'Drugi rig');
        $performance = $this->performance($this->show($this->editor, 'sever', true), $this->venue);
        $performance->setPatchRevision($patch->getLatestRevision());
        $this->em()->flush();
        $paths = array_map(static fn (PatchRevision $revision): string => $storage->path($revision->getStorageKey()), [$patch->getLatestRevision(), $kept->getLatestRevision()]);
        $this->signInToAdminView($this->user('alma', ['sever' => CrewRole::Editor], admin: true));

        $this->get('/records/patch/'.$patch->getId().'/delete');
        self::assertSelectorTextContains('main', 'Patch se izbriše z vsemi različicami.');
        $this->client->submitForm('Trajno izbriši');
        self::assertResponseRedirects('/venues/'.$this->venue->getId());
        self::assertFileDoesNotExist($paths[0]);
        self::assertFileExists($paths[1]);
        self::assertNull($this->again($performance)->getPatchRevision());

        $this->get('/records/venue/'.$this->venue->getId().'/delete');
        self::assertSelectorTextContains('main', '1 patch, 1 izvedba');
        $this->client->submitForm('Trajno izbriši', ['confirm' => 'Gledališče Primer']);
        self::assertResponseRedirects('/venues');
        self::assertFileDoesNotExist($paths[1]);
        self::assertSame(0, $this->rows('patch_revision'));
    }

    public function testAnArchivedPatchCanBeBroughtBack(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $this->client->request('POST', '/records/patch/'.$patch->getId().'/archive', ['_token' => $this->actionToken($this->venue)]);
        self::assertResponseRedirects('/patches/'.$patch->getId());
        $this->get('/venues/'.$this->venue->getId());
        self::assertSelectorTextNotContains('main', 'Hišni rig');
        self::assertSelectorTextContains('.missing', 'Dodaj patch');
        $this->client->request('POST', '/patches/'.$patch->getId());
        self::assertResponseStatusCodeSame(403);

        $this->get('/venues/'.$this->venue->getId().'/archived');
        self::assertSelectorTextContains('main', 'Hišni rig');
        $this->client->submitForm('Obnovi');
        $this->get('/venues/'.$this->venue->getId());
        self::assertSelectorTextContains('#patches', 'Hišni rig');
    }
}
