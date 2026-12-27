<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Storage\FileStorage;
use App\Tests\Support\SampleFiles;

final class DeletionTest extends AppTestCase
{
    /** A contact is personal data. After deletion the name is nowhere in the database, the log included. */
    public function testAContactIsDeletedWithoutATrace(): void
    {
        $editor = $this->user('nina', ['north' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'north', true);
        $contact = $this->contact($editor, 'north', true, $venue, 'Nadležna Oseba');
        $this->signIn($this->user('admin', admin: true));

        $this->get('/records/contact/'.$contact->getId().'/delete');
        self::assertSelectorTextContains('main', 'Nadležna Oseba');
        $token = $this->client->getCrawler()->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', '/records/contact/'.$contact->getId().'/delete', ['_token' => $token]);
        self::assertResponseRedirects('/contacts', 303);

        self::assertSame(0, $this->em()->getRepository(Contact::class)->count());
        $tables = $this->db()->fetchFirstColumn("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");
        self::assertContains('activity_entry', $tables);
        foreach ($tables as $table) {
            foreach (['Nadležna', '000 111'] as $trace) {
                self::assertSame(0, (int) $this->db()->fetchOne(\sprintf('SELECT count(*) FROM %s t WHERE t::text LIKE ?', $table), ['%'.$trace.'%']), $table);
            }
        }
        self::assertSame(1, (int) $this->db()->fetchOne("SELECT count(*) FROM activity_entry WHERE action = 'deleted' AND subject_type = 'Contact'"));
    }

    public function testAnEditorDeletesOnlyWhatNobodyElseSees(): void
    {
        $editor = $this->user('nina', ['north' => CrewRole::Editor]);
        $mine = $this->contact($editor, null, false);
        $crews = $this->contact($editor, 'north', false);
        $this->signIn($editor);

        $this->get('/records/contact/'.$crews->getId().'/delete');
        self::assertResponseStatusCodeSame(403);
        $token = $this->get('/records/contact/'.$mine->getId().'/delete')->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', '/records/contact/'.$mine->getId().'/delete', ['_token' => $token]);
        self::assertResponseStatusCodeSame(303);
    }

    public function testAVenueIsDeletedOnlyAfterTypingItsName(): void
    {
        $editor = $this->user('nina', ['north' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'north', true, 'Kino Šiška');
        $this->contact($editor, 'north', false, $venue);
        $this->equipment($venue);
        $file = $this->attachment($venue, $editor, 'north', true, 'Photo', SampleFiles::upload('a.jpg', SampleFiles::photo()));
        $key = $file->getLatestRevision()->getStorageKey();
        $storage = static::getContainer()->get(FileStorage::class);
        $stored = $storage->path($key);
        $thumbnail = $storage->thumbnailPath($key);
        self::assertFileExists($stored);
        self::assertNotNull($thumbnail);
        $this->signIn($this->user('admin', admin: true));

        $path = '/records/venue/'.$venue->getId().'/delete';
        $token = $this->get($path)->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'kino']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->em()->getRepository(Venue::class)->count());
        $this->client->request('POST', $path, ['confirm' => 'Kino Šiška']);
        self::assertResponseStatusCodeSame(403, 'Without the token.');

        $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'Kino Šiška']);
        self::assertResponseRedirects('/', 303);
        self::assertSame(0, $this->em()->getRepository(Venue::class)->count());
        self::assertSame(0, $this->em()->getRepository(Attachment::class)->count());
        self::assertSame(1, $this->em()->getRepository(Contact::class)->count(), 'Contacts stay; they may belong to other venues too.');
        self::assertFileDoesNotExist($stored);
        self::assertFileDoesNotExist($thumbnail);
    }

    public function testTheLogNamesOnlyWhatEverybodySees(): void
    {
        $editor = $this->user('nina', ['north' => CrewRole::Editor]);
        $shared = $this->venue($editor, 'north', true, 'Shared Hall');
        $secret = $this->venue($editor, 'north', false, 'Secret Hall');
        $this->contact($editor, 'north', true, $shared, 'Some Person');
        $this->attachment($secret, $editor, 'north', true, 'Secret plan');
        $this->equipment($secret, 'Secret lamp');

        $log = implode("\n", array_filter($this->db()->fetchFirstColumn('SELECT subject_label FROM activity_entry')));

        self::assertStringContainsString('Shared Hall', $log);
        self::assertStringNotContainsString('Secret', $log);
        self::assertStringNotContainsString('Some Person', $log);
    }
}
