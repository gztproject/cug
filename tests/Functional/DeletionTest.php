<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\ContactLink;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;

final class DeletionTest extends AppTestCase
{
    /** A contact is personal data. After deletion the name is nowhere in the database, the log included. */
    public function testAContactIsDeletedWithoutATrace(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true);
        $contact = $this->contact($editor, 'sever', true, $venue, 'Nadležna Oseba');
        $this->em()->persist(ContactLink::between($this->show($editor, 'sever', true), $contact));
        $this->em()->flush();
        $this->signInToAdminView($this->user('alma', admin: true));

        $this->get('/records/contact/'.$contact->getId().'/delete');
        self::assertSelectorTextContains('main', 'Nadležna Oseba');
        $token = $this->client->getCrawler()->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', '/records/contact/'.$contact->getId().'/delete', ['_token' => $token]);
        self::assertResponseRedirects('/contacts', 303);

        self::assertSame(0, $this->em()->getRepository(Contact::class)->count());
        $tables = $this->column("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");
        self::assertContains('activity_entry', $tables);
        foreach ($tables as $table) {
            foreach (['Nadležna', '000 111'] as $trace) {
                self::assertSame(0, $this->rows($table, 't::text LIKE :trace', ['trace' => '%'.$trace.'%']), $table);
            }
        }
        self::assertSame(1, $this->rows('activity_entry', "action = 'deleted' AND subject_type = 'Contact'"));
    }

    public function testAnEditorDeletesContactsAndWhatNobodyElseSees(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $mine = $this->venue($editor, null, false, 'Moja dvorana');
        $crews = $this->venue($editor, 'sever', false);
        $person = $this->contact($editor, 'sever', false);
        $this->signIn($editor);

        $this->get('/records/venue/'.$crews->getId().'/delete');
        self::assertResponseStatusCodeSame(403);
        foreach (['/records/venue/'.$mine->getId().'/delete' => 'Moja dvorana', '/records/contact/'.$person->getId().'/delete' => ''] as $path => $name) {
            $token = $this->get($path)->filter('main input[name="_token"]')->attr('value');
            $this->client->request('POST', $path, ['_token' => $token, 'confirm' => $name]);
            self::assertResponseStatusCodeSame(303, $path);
        }
        self::assertSame(1, $this->rows('venue'));
        self::assertSame(0, $this->rows('contact'));
    }

    public function testAVenueIsDeletedOnlyAfterTypingItsName(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true, 'Kino Šiška');
        $this->contact($editor, 'sever', false, $venue);
        $this->equipment($venue);
        $file = $this->attachment($venue, $editor, 'sever', true, 'Fotografija', SampleFiles::upload('a.jpg', SampleFiles::photo()));
        $key = $file->getLatestRevision()->getStorageKey();
        $storage = static::getContainer()->get(FileStorage::class);
        $stored = $storage->path($key);
        $thumbnail = $storage->thumbnailPath($key);
        self::assertFileExists($stored);
        self::assertNotNull($thumbnail);
        $this->signInToAdminView($this->user('alma', admin: true));

        $path = '/records/venue/'.$venue->getId().'/delete';
        $token = $this->get($path)->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'kino']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->em()->getRepository(Venue::class)->count());
        $this->client->request('POST', $path, ['confirm' => 'Kino Šiška']);
        self::assertResponseStatusCodeSame(403, 'Without the token.');

        $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'Kino Šiška']);
        self::assertResponseRedirects('/venues', 303);
        self::assertSame(0, $this->em()->getRepository(Venue::class)->count());
        self::assertSame(0, $this->em()->getRepository(Attachment::class)->count());
        self::assertSame(1, $this->em()->getRepository(Contact::class)->count(), 'Contacts stay; they may belong to other venues too.');
        self::assertFileDoesNotExist($stored);
        self::assertFileDoesNotExist($thumbnail);
    }

    public function testAShowIsDeletedWithItsPerformancesAndFiles(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true);
        $show = $this->show($editor, 'sever', true, 'Zadnja predstava');
        $this->contact($editor, 'sever', false, $show);
        $kept = $this->path($this->attachment($venue, $editor, 'sever', true));
        $gone = [
            $this->path($this->attachment($show, $editor, 'sever', true)),
            $this->path($this->attachment($this->performance($show, $venue), $editor, 'sever', true)),
        ];
        $this->signInToAdminView($this->user('alma', admin: true));

        $path = '/records/show/'.$show->getId().'/delete';
        $page = $this->get($path);
        self::assertStringContainsString('izvedbe (1), datoteke (2)', $page->filter('main')->text());
        $token = $page->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'Predzadnja predstava']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'Zadnja predstava']);
        self::assertResponseRedirects('/shows', 303);

        self::assertSame([0, 0, 0, 1, 1, 1], array_map($this->rows(...), ['show', 'performance', 'show_contact', 'attachment', 'venue', 'contact']));
        self::assertFileExists($kept);
        array_map(self::assertFileDoesNotExist(...), $gone);
    }

    /** A show survives its venue; what happened there doesn't. */
    public function testAVenueTakesThePerformancesAndTheirFilesWithIt(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true, 'Stara dvorana');
        $show = $this->show($editor, 'sever', false);
        $kept = $this->path($this->attachment($show, $editor, 'sever', false));
        $gone = $this->path($this->attachment($this->performance($show, $venue), $editor, 'sever', false));
        $this->signInToAdminView($this->user('alma', admin: true));

        $path = '/records/venue/'.$venue->getId().'/delete';
        $page = $this->get($path);
        self::assertStringContainsString('1 izvedba in 1 datoteka', $page->filter('main')->text());
        self::assertStringNotContainsString('Izmišljena predstava', $page->text(), 'It is not shared, so not even an administrator reads its title.');
        $this->client->request('POST', $path, ['_token' => $page->filter('main input[name="_token"]')->attr('value'), 'confirm' => 'Stara dvorana']);
        self::assertResponseRedirects('/venues', 303);

        self::assertSame([1, 0, 1], array_map($this->rows(...), ['show', 'performance', 'attachment']));
        self::assertFileExists($kept);
        self::assertFileDoesNotExist($gone);
    }

    private function path(Attachment $attachment): string
    {
        return static::getContainer()->get(FileStorage::class)->path($attachment->getLatestRevision()->getStorageKey());
    }

    public function testTheLogNamesOnlyWhatEverybodySees(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $shared = $this->venue($editor, 'sever', true, 'Skupna dvorana');
        $secret = $this->venue($editor, 'sever', false, 'Skrivna dvorana');
        $this->contact($editor, 'sever', true, $shared, 'Neka Oseba');
        $this->attachment($secret, $editor, 'sever', true, 'Skrivni načrt');
        $this->equipment($secret, 'Skrivna luč');
        $show = $this->show($editor, 'sever', true, 'Skupna predstava');
        $this->performance($show, $secret);
        $this->attachment($this->performance($show, $secret), $editor, 'sever', true, 'Skrivni posnetek');
        $this->performance($this->show($editor, 'sever', false, 'Skrivna predstava'), $shared);

        $log = implode("\n", $this->column('SELECT subject_label FROM activity_entry'));

        self::assertStringContainsString('Skupna dvorana', $log);
        self::assertStringContainsString('Skupna predstava, 12. 3. 2026', $log);
        self::assertStringNotContainsString('Skriv', $log);
        self::assertStringNotContainsString('Neka Oseba', $log);
    }
}
