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
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleVenueFile;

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
        self::assertSelectorTextContains('.lead', '4 naprave, univerzuma 1, 2');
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

    public function testAFileOfANewerVersionIsKeptWithoutAPreview(): void
    {
        $contents = SampleVenueFile::json(changes: ['version' => 2, 'patch' => 'drugače']);
        $this->get('/venues/'.$this->venue->getId().'/patches/new');
        $this->submit('patch', ['name' => 'Iz prihodnosti'], ['file' => SampleVenueFile::upload($contents)]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        self::assertSelectorTextContains('main', 'Datoteka je iz novejše aplikacije (oblika 2)');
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
