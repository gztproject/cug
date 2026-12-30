<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AppRelease\AppReleases;
use App\Entity\IncomingEvent;
use App\Entity\User;
use App\Entity\VenueImport;
use App\Entity\VenueLink;
use App\Enum\Confidence;
use App\Enum\CrewRole;
use App\Service\AttachmentManager;
use App\Tests\Support\FakeCalendars;
use App\Tests\Support\SampleExchange;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleRigs;
use App\Tests\Support\SampleShows;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;

/** What holds on every page, and what the database and the commands guarantee. */
final class SiteTest extends AppTestCase
{
    use AppClientTrait;

    public function testEveryPageHasItsTextsInBothLanguages(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Administrator], admin: true);
        $crew = $this->crew('sever')->setCalendarEnabled(true);
        $member = $this->user('drago', ['sever' => CrewRole::Viewer])->getMembershipIn($crew);
        self::assertNotNull($member);
        $venue = $this->venue($user, 'sever', true)->setLatitude(46.05)->setLongitude(14.5);
        $contact = $this->contact($user, 'sever', false, $venue);
        $item = $this->equipment($venue);
        $this->equipment($venue, 'Stara luč')->setKind(null);
        $file = $this->attachment($venue, $user, 'sever', false);
        $show = $this->show($user, 'sever', false);
        $rig = $this->attachment($show, $user, 'sever', true, 'Rig', SampleFiles::upload('hala.mvr', SampleRigs::hall()));
        $cues = $this->attachment($show, $user, 'sever', true, 'Zvok', SampleFiles::upload('zvok.lsp', SampleShows::theatre()));
        static::getContainer()->get(AttachmentManager::class)->addRevision($cues, SampleFiles::upload('zvok.lsp', SampleShows::show(['id' => 'grom', 'name' => 'Grom daleč'])));
        $performance = $this->performance($show, $venue, problems: 'Dimer 4 je izpadel.');
        $this->contact($user, 'sever', false, $show);
        $this->attachment($performance, $user, 'sever', false);
        $seating = $this->plan($venue, [['name' => 'Parter', 'rows' => '1: 1-4', 'accessible' => '1: 1', 'restricted' => '1: 4']]);
        $patch = $this->patch($venue, $user, 'sever', false);
        $performance->setPatchRevision($patch->getLatestRevision());
        $link = new VenueLink($venue)->setTitle('Tloris')->setUrl('https://example.org/tloris.pdf');
        $venue->addLink($link);
        $venue->originFrom(Uuid::v4(), Uuid::v4())->describe(Confidence::Low, new \DateTimeImmutable(), 'Izmišljeno.', ['https://example.org/'], new \DateTimeImmutable());
        $import = new VenueImport($user, SampleExchange::json([
            SampleExchange::venue(['name' => 'Nova dvorana', 'city' => 'Novo mesto', 'provenance' => ['confidence' => 'low'], 'equipment' => [SampleExchange::item(['kind' => 'sound_console', 'condition' => 'worn'])], 'links' => [SampleExchange::link()]]),
            SampleExchange::venue(['name' => 'Gledališče Primer', 'city' => 'Škofja Loka', 'address' => 'Izmišljena 1', 'spaces' => [SampleExchange::space(), SampleExchange::space(['name' => 'Mali oder', 'capacity' => 40])]]),
            SampleExchange::venue(['name' => '', 'spaces' => [], 'latitude' => 91]),
        ]), new \DateTimeImmutable());
        $this->em()->persist($import);
        $this->em()->flush();
        $soon = new \DateTimeImmutable('+2 weeks')->format('Ymd\THis');
        $source = $this->sharedCalendar($user, 'sever', FakeCalendars::put('gostovanja', "UID:a\nSUMMARY:Izmišljena predstava\nLOCATION:Škofja Loka\nDTSTART:$soon", "UID:b\nSUMMARY:Sestanek\nDTSTART:$soon"));
        $incoming = $this->em()->getRepository(IncomingEvent::class)->findOneBy(['title' => 'Sestanek']);
        self::assertNotNull($incoming);
        $release = static::getContainer()->get(AppReleases::class)->add('0.1.0-beta.2', SampleFiles::upload('unbound512.apk', SampleFiles::apk()), 'Novo okno.');
        $this->em()->flush();
        $this->connect($user);
        $this->signInToAdminView($this->again($user));
        $consent = $this->authorizePath();
        $refused = $this->authorizePath(['client_id' => 'neznana']);
        $status = ['/no-such-page' => 404, $refused => 401];

        $titles = [];
        foreach (['sl', 'en'] as $locale) {
            $this->again($user)->setLocale($locale);
            $this->em()->flush();
            // Choosing a language sets both. Pages that don't exist only know the cookie.
            $this->client->getCookieJar()->set(new Cookie('language', $locale));
            foreach ([
                '/', '/venues', '/venues?archived=1', '/venues?only=due', '/venues?only=patch', '/venues/new', '/account', '/contacts', '/contacts/new', '/search?q=a', '/search', '/no-such-page',
                ...array_map(static fn (string $page): string => '/venues/'.$venue->getId().$page, ['', '/send', '/sheet', '/equipment/import', '/sheet?chosen=1&parts[]=patches&parts[]=photos', '/edit', '/archived', '/spaces/new', '/something-changed', '/contacts/new', '/contacts/add', '/equipment/new', '/files/new', '/files/new?kind=photo', '/performances/new']),
                '/shows', '/shows?archived=1', '/shows/new', '/search?q=predstava',
                ...array_map(static fn (string $page): string => '/shows/'.$show->getId().$page, ['', '/send', '/edit', '/archived', '/contacts/new', '/contacts/add', '/files/new', '/files/new?kind=photo', '/performances/new', '/performances/new?venue=x', '/performances/bulk']),
                ...array_map(static fn (string $page): string => '/performances/'.$performance->getId().$page, ['', '/edit', '/files/new', '/people', '/sheet', '/sheet?chosen=1&parts[]=people&parts[]=equipment']),
                '/calendar', '/calendar?mine=1', '/calendar/new', '/calendar/links', '/shows/new?calendar=1',
                '/calendar/incoming', '/calendar/incoming/'.$incoming->getId(), '/calendar/sources', '/calendar/sources/new/'.$crew->getId(), '/calendar/sources/'.$source->getId().'/edit',
                '/seating/'.$seating->getId(), '/seating/'.$seating->getId().'/edit', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/seating/new', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/bars', '/records/seating/'.$seating->getId().'/delete',
                '/venues/'.$venue->getId().'/patches/new', '/patches/'.$patch->getId(), '/patches/'.$patch->getId().'/revisions/1', '/patches/'.$patch->getId().'/changes', '/patches/'.$patch->getId().'/edit', '/patches/'.$patch->getId().'/heads', '/records/patch/'.$patch->getId().'/delete',
                '/records/show/'.$show->getId().'/delete', '/records/performance/'.$performance->getId().'/delete',
                '/contacts/'.$contact->getId(), '/contacts/'.$contact->getId().'/edit', '/equipment/'.$item->getId().'/edit',
                '/files/'.$file->getId(), '/files/'.$file->getId().'/edit',
                '/files/'.$cues->getId(), '/files/'.$cues->getId().'/changes',
                '/files/'.$rig->getId(), '/files/'.$rig->getId().'/patch',
                '/records/venue/'.$venue->getId().'/delete', '/records/contact/'.$contact->getId().'/delete', '/records/file/'.$file->getId().'/delete',
                '/waiting', '/venues/map', '/venues/import', '/venues/import/'.$import->getId(), '/venues/export', '/venues/export?venue='.$venue->getId(), '/venues/'.$venue->getId().'/links/new', '/venue-links/'.$link->getId().'/edit', '/crews', '/crews/'.$crew->getId(), '/crews/'.$crew->getId().'/edit', '/crews/'.$crew->getId().'/invite', '/memberships/'.$member->getId().'/edit',
                '/venues/'.$venue->getId().'/claim', '/admin/venue-claims', '/admin/invite', '/admin/mail', '/admin/status', '/admin/unbound512', '/admin/unbound512/'.$release->getId().'/delete', '/unbound512', '/ideas/new',
                $consent, $refused,
            ] as $path) {
                $page = $this->get($path);
                self::assertResponseStatusCodeSame($status[$path] ?? 200, $path);
                self::assertSame($locale, $page->filter('html')->attr('lang'), $path);
                self::assertCount(1, $page->filter('h1'), $path);
                self::assertDoesNotMatchRegularExpression('/\b(account|activity|admin|admin_view|api|attachment|calendar|claim|contact|crew|cue|equipment|export|idea|import|incoming|invitation|letter|library|map|feedback|flash|form|link|login|nav|oauth|origin|patch|performance|push|record|rig|role|scope|search|show|source|space|test_site|unbound|venue)\.[a-z_]{3,}/', $page->filter('body')->text(), $path);
                self::assertCount(\in_array($path, ['/no-such-page', $consent], true) ? 0 : 1, $page->filter('form[role="search"], .site-search'), 'The search is on every page: '.$path);
                $titles[$path][] = $page->filter('title')->text();
            }
        }
        self::assertNotSame($titles['/contacts'][0], $titles['/contacts'][1]);
    }

    public function testSecurityHeaders(): void
    {
        $this->get('/login');
        $headers = $this->client->getResponse()->headers;
        $policy = (string) $headers->get('Content-Security-Policy');

        self::assertStringContainsString("default-src 'none'", $policy);
        self::assertStringContainsString("form-action 'self'", $policy);
        self::assertStringContainsString("frame-ancestors 'none'", $policy);
        self::assertStringNotContainsString('unsafe', $policy);
        self::assertStringNotContainsString('*', $policy);
        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $headers->get('X-Frame-Options'));
        self::assertNotNull($headers->get('Referrer-Policy'));
    }

    #[TestWith(['en-GB,en;q=0.9'])]
    #[TestWith(['de'])]
    public function testTheSiteIsSlovenianUntilSomebodyChoosesEnglish(string $browser): void
    {
        $page = $this->client->request('GET', '/login', server: ['HTTP_ACCEPT_LANGUAGE' => $browser]);
        self::assertSame('sl', $page->filter('html')->attr('lang'));
        self::assertSame('Prijava', $page->filter('h1')->text());

        $this->client->submit($page->filter('form[action="/preferences/language/en"]')->form());
        self::assertSame('Sign in', $this->get('/login')->filter('h1')->text());
    }

    #[TestWith(['/contacts', '/contacts'])]
    #[TestWith(['//evil.example.org', '/'])]
    #[TestWith(['/\\evil.example.org', '/'])]
    #[TestWith(['https://evil.example.org', '/'])]
    #[TestWith(["/a\nb", '/'])]
    public function testChoosingALanguageStaysOnThisSite(string $target, string $expected): void
    {
        $token = $this->get('/login')->filter('form[action="/preferences/language/en"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/preferences/language/en', ['_token' => $token, 'target' => $target]);

        self::assertResponseRedirects($expected, 303);
        self::assertSame('en', $this->get('/login')->filter('html')->attr('lang'));
    }

    public function testHealth(): void
    {
        $this->get('/healthz');
        self::assertResponseIsSuccessful();
        self::assertSame("ok\n", $this->client->getResponse()->getContent());
    }

    /** Asked by whatever watches the site from outside, so without signing in. What it says when they stop is in TaskWatchTest. */
    public function testHealthOfTheRegularTasks(): void
    {
        $this->get('/healthz/tasks');
        self::assertResponseIsSuccessful();
        self::assertSame("ok\n", $this->client->getResponse()->getContent());
    }

    /** The rules hold even for something that writes past the entities. */
    #[TestWith(["UPDATE venue SET visibility = 'crew', crew_id = NULL"])]
    #[TestWith(["UPDATE venue SET visibility = 'owner'"])]
    #[TestWith(["UPDATE venue SET visibility = 'public'"])]
    #[TestWith(['UPDATE attachment SET venue_id = NULL'])]
    #[TestWith(['UPDATE attachment SET space_id = (SELECT id FROM space LIMIT 1)'])]
    #[TestWith(['UPDATE attachment SET show_id = (SELECT id FROM show LIMIT 1)'])]
    #[TestWith(['UPDATE attachment SET performance_id = (SELECT id FROM performance LIMIT 1)'])]
    #[TestWith(["UPDATE show SET visibility = 'crew', crew_id = NULL"])]
    #[TestWith(["UPDATE show SET visibility = 'owner'"])]
    #[TestWith(['UPDATE performance SET ends_on = starts_on - 1'])]
    #[TestWith(['UPDATE performance SET space_id = NULL'])]
    #[TestWith(['INSERT INTO attachment_revision SELECT gen_random_uuid(), attachment_id, number, storage_key, original_filename, mime_type, size, sha256, preview_type, note FROM attachment_revision'])]
    #[TestWith(["UPDATE venue SET owner_confirmed_at = now(), visibility = 'crew'"])]
    #[TestWith(['INSERT INTO installation (id) VALUES (gen_random_uuid())'])]
    #[TestWith(["INSERT INTO venue_link (id, venue_id, title, url, kind, created_at, updated_at) SELECT gen_random_uuid(), id, 'x', 'javascript:alert(1)', 'other', now(), now() FROM venue"])]
    #[TestWith(["UPDATE app_user SET email = 'isti@example.org'"])]
    public function testTheDatabaseRefuses(string $sql): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->user('drago');
        $venue = $this->venue($user, 'sever', true);
        $this->attachment($venue, $user, 'sever', false);
        $this->performance($this->show($user, 'sever', false), $venue);

        if (str_starts_with($sql, 'INSERT INTO attachment_revision')) {
            // The same number twice, with every other column copied as it is.
            $columns = $this->column("SELECT column_name FROM information_schema.columns WHERE table_name = 'attachment_revision' AND column_name NOT IN ('id', 'storage_key')");
            $list = implode(', ', $columns);
            $sql = "INSERT INTO attachment_revision (id, storage_key, {$list}) SELECT gen_random_uuid(), 'ff/'||repeat('0', 30), {$list} FROM attachment_revision";
        }

        try {
            $this->db()->executeStatement($sql);
        } catch (DriverException $exception) {
            self::assertStringStartsWith('23', (string) $exception->getSQLState(), 'An integrity rule, not a mistake in the statement.');

            return;
        }
        self::fail('The database accepted it.');
    }

    public function testTheFirstAdministratorComesFromTheConsole(): void
    {
        $command = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:user:create-admin'));
        $command->setInputs(['Ana@Example.org', 'Ana Primer', self::PASSWORD, self::PASSWORD, 'Ekipa Šiška']);

        self::assertSame(0, $command->execute([], ['interactive' => true]), $command->getDisplay());
        self::assertStringNotContainsString(self::PASSWORD, $command->getDisplay());
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'ana@example.org']);
        self::assertNotNull($user);
        self::assertTrue($user->isAdmin());
        self::assertTrue($user->isAdministratorOf($this->crew('ekipa-siska')));

        // The next one is put in a crew that there is.
        $command->setInputs(['bor@example.org', 'Bor Primer', self::PASSWORD, self::PASSWORD, 'ekipa-siska']);
        self::assertSame(0, $command->execute([], ['interactive' => true]), $command->getDisplay());
        self::assertTrue($this->em()->getRepository(User::class)->findOneBy(['email' => 'bor@example.org'])?->isAdministratorOf($this->crew('ekipa-siska')));
    }

    public function testMissingChangedAndStrayFilesAreFound(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($user, 'sever', true);
        $storage = static::getContainer()->get(\App\Storage\FileStorage::class);
        // Files of earlier tests are still there, although their rows are gone.
        foreach (iterator_to_array($storage->keys(), false) as $key) {
            $storage->remove($key);
        }
        [$good, $changed, $missing] = array_map(
            fn (string $title): string => $storage->path($this->attachment($venue, $user, 'sever', false, $title)->getLatestRevision()->getStorageKey()),
            ['dobra', 'spremenjena', 'manjkajoča'],
        );
        $command = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:files:verify'));
        self::assertSame(0, $command->execute([]), $command->getDisplay());

        file_put_contents($changed, 'x', \FILE_APPEND);
        unlink($missing);
        $stray = \dirname($good).'/'.str_repeat('0', 30);
        file_put_contents($stray, 'x');

        self::assertSame(1, $command->execute(['--delete-stray' => true]));
        self::assertStringContainsString('3 files checked, 2 missing or changed, 1 stray (deleted)', $command->getDisplay());
        self::assertFileExists($good);
        self::assertFileDoesNotExist($stray);
    }
}
