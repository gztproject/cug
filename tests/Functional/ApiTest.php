<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Stage\Bar;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleVenueFile;
use PHPUnit\Framework\Attributes\TestWith;

/** Reading. What is published through the API is in ApiPublishTest. */
final class ApiTest extends AppTestCase
{
    use AppClientTrait;

    private User $editor;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true);
    }

    public function testAnAppFindsItsWayFromTheAddressAlone(): void
    {
        $this->client->request('GET', '/.well-known/cug');
        self::assertResponseIsSuccessful();
        $this->assertContract('/.well-known/cug', 'GET');
        self::assertSame('http://localhost/oauth/authorize', $this->value('authorization_endpoint'));
        self::assertSame(['v1'], $this->value('api_versions'));
        self::assertSame(8 * 1024 * 1024, $this->value('max_patch_bytes'));
        self::assertStringNotContainsString('Set-Cookie', (string) $this->client->getResponse()->headers);

        $this->client->request('GET', '/api/openapi.json');
        self::assertResponseIsSuccessful();
        self::assertSame([['url' => 'http://localhost']], $this->value('servers'));
    }

    public function testEveryAddressIsDescribedAndClosedWithoutAToken(): void
    {
        $routes = static::getContainer()->get('router')->getRouteCollection();
        $seen = 0;
        foreach ($routes as $name => $route) {
            if (!str_starts_with($name, 'api_') || \in_array($name, ['api_discovery', 'api_openapi'], true)) {
                continue;
            }
            ++$seen;
            $path = str_replace(['{id}', '{number}'], [$this->venue->getId()->toRfc4122(), '1'], $route->getPath());
            foreach ([null, 'Bearer izmišljen', 'Bearer '.implode('.', array_map(base64_encode(...), ['{"alg":"none"}', '{"sub":"'.$this->editor->getId().'"}', '']))] as $header) {
                $this->client->request($route->getMethods()[0], $path, server: null === $header ? [] : ['HTTP_AUTHORIZATION' => $header]);
                self::assertResponseStatusCodeSame(401, $path);
                self::assertStringStartsWith('Bearer', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
                self::assertSame('urn:cug:problem:unauthorized', $this->value('type'));
                $this->assertContract($path, $route->getMethods()[0]);
            }
        }
        self::assertSame(12, $seen);

        // Being signed in on the site isn't enough either.
        $this->signIn($this->editor);
        $this->get('/api/v1/me');
        self::assertResponseStatusCodeSame(401);
    }

    public function testMe(): void
    {
        $tokens = $this->connect($this->editor, 'library.read');
        self::assertSame(200, $this->api($tokens, '/me'));

        self::assertSame('Nina', $this->value('name'));
        self::assertSame(['library.read'], $this->value('scopes'));
        self::assertSame([['id' => $this->crew('sever')->getId()->toRfc4122(), 'name' => $this->crew('sever')->getName(), 'role' => 'editor']], $this->value('crews'));
    }

    public function testSigningOutInTheApp(): void
    {
        $tokens = $this->connect($this->editor, 'library.read');
        self::assertSame(204, $this->api($tokens, '/me/device', 'DELETE'));
        self::assertSame(401, $this->api($tokens, '/me'));
        self::assertSame(0, $this->rows('connected_device') + $this->rows('oauth2_access_token') + $this->rows('oauth2_refresh_token'));
    }

    public function testAVenueWithEverythingThere(): void
    {
        $this->venue->setRemarks('Ključ ima **hišnik**.')->setLatitude(46.0)->setLongitude(14.5);
        $this->venue->getActiveSpaces()[0]->setBars([Bar::fromArray(['name' => 'Cug 1', 'kind' => 'fly_bar', 'distance' => 1500, 'length' => 12000, 'height' => 6250, 'load' => 200])]);
        $contact = $this->contact($this->editor, 'sever', true, $this->venue);
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $show = $this->show($this->editor, 'sever', true);
        $performance = $this->performance($show, $this->venue, problems: 'Dimer 4 je izpadel.');
        $performance->setPatchRevision($patch->getLatestRevision());
        $file = $this->attachment($this->venue, $this->editor, 'sever', true);
        $this->em()->flush();
        $tokens = $this->connect($this->editor);

        self::assertSame(200, $this->api($tokens, '/venues/'.$this->venue->getId()));
        self::assertSame('Gledališče Primer', $this->value('name'));
        self::assertSame(46, $this->value('latitude'));
        self::assertSame('Ključ ima **hišnik**.', $this->value('remarks'));
        // In metres, like every other length.
        self::assertSame([['name' => 'Cug 1', 'kind' => 'fly_bar', 'distance' => 1.5, 'offset' => null, 'length' => 12, 'angle' => null, 'height' => 6.25, 'load' => 200]], $this->value('spaces.0.bars'));
        self::assertSame([$contact->getName()], $this->value('contacts.*.name'));
        self::assertSame([$patch->getId()->toRfc4122()], $this->value('patches.*.id'));
        self::assertSame([1, 2], $this->value('patches.0.newest_revision.universes'));
        self::assertSame('Dimer 4 je izpadel.', $this->value('performances.0.problems'));
        self::assertSame('confirmed', $this->value('performances.0.status'));
        self::assertSame(['id' => $patch->getId()->toRfc4122(), 'name' => 'Hišni rig', 'revision' => 1], $this->value('performances.0.patch'));
        self::assertTrue($this->value('can_publish'));

        self::assertSame(200, $this->api($tokens, '/shows/'.$show->getId()));
        self::assertSame('Gledališče Primer', $this->value('performances.0.venue.name'));

        self::assertSame(200, $this->api($tokens, '/patches/'.$patch->getId()));
        self::assertSame(SampleVenueFile::ID, $this->value('external_id'));

        self::assertSame(200, $this->api($tokens, '/attachments/'.$file->getId().'/file'));
        self::assertSame(SampleFiles::pdf('različica A'), $this->client->getInternalResponse()->getContent());
    }

    public function testAPerformanceWithoutAVenueHasAPlace(): void
    {
        $show = $this->show($this->editor, 'sever', true);
        $there = $this->performance($show, $this->venue);
        $elsewhere = new Performance($show)->setPlaceName('Grajski trg')->setPlaceAddress('Izmišljena pot 3, 2250 Ptuj')->setStartsOn(new \DateTimeImmutable('2031-03-15'));
        $this->em()->persist($elsewhere);
        $this->em()->flush();
        $tokens = $this->connect($this->editor);

        self::assertSame(200, $this->api($tokens, '/shows/'.$show->getId()));
        $of = fn (string $number, string ...$fields): array => array_map(fn (string $field): mixed => $this->value("performances.$number.$field"), $fields);
        $numbers = [$this->text('performances.0.id') => '0', $this->text('performances.1.id') => '1'];
        self::assertSame(
            [null, null, null, 'Grajski trg', 'Izmišljena pot 3, 2250 Ptuj'],
            $of($numbers[$elsewhere->getId()->toRfc4122()], 'venue', 'space_id', 'patch', 'place.name', 'place.address'),
        );
        self::assertSame(
            [$this->venue->getId()->toRfc4122(), $there->getSpace()?->getId()->toRfc4122(), null],
            $of($numbers[$there->getId()->toRfc4122()], 'venue.id', 'space_id', 'place'),
        );

        // The app reads these, and can't open the venue when one has no title or no first day.
        self::assertSame(200, $this->api($tokens, '/venues/'.$this->venue->getId()));
        self::assertSame([$there->getId()->toRfc4122()], $this->value('performances.*.id'));
        self::assertSame([$show->getTitle(), $there->getStartsOn()?->format('Y-m-d')], [$this->value('performances.0.show.title'), $this->value('performances.0.starts_on')]);
    }

    public function testAPatchFileIsNotSentTwice(): void
    {
        $patch = $this->patch($this->venue, $this->editor, 'sever', true);
        $tokens = $this->connect($this->editor);
        $path = '/patches/'.$patch->getId().'/revisions/1/file';

        self::assertSame(200, $this->api($tokens, $path));
        self::assertSame(SampleVenueFile::json(), $this->client->getInternalResponse()->getContent());
        $etag = (string) $this->client->getResponse()->headers->get('ETag');
        self::assertSame('"'.hash('sha256', SampleVenueFile::json()).'"', $etag);
        self::assertSame(304, $this->api($tokens, $path, headers: ['If-None-Match' => $etag]));
        self::assertSame(404, $this->api($tokens, '/patches/'.$patch->getId().'/revisions/2/file'));
    }

    /** The app sees neither more nor less than its user does on the site. */
    public function testAnotherCrewSeesOnlyWhatIsShared(): void
    {
        $hidden = $this->venue($this->editor, 'sever', false, 'Skriti oder');
        $patch = $this->patch($this->venue, $this->editor, 'sever', false, 'Rig naše turneje');
        $show = $this->show($this->editor, 'sever', false);
        $this->performance($show, $this->venue);
        $file = $this->attachment($this->venue, $this->editor, 'sever', false);
        $this->contact($this->editor, 'sever', false, $this->venue);
        $tokens = $this->connect($this->user('tine', ['jug' => CrewRole::Editor]));

        self::assertSame(200, $this->api($tokens, '/venues'));
        self::assertSame(['Gledališče Primer'], $this->value('items.*.name'));
        self::assertSame(200, $this->api($tokens, '/venues/'.$this->venue->getId()));
        foreach (['contacts', 'patches', 'performances', 'attachments'] as $list) {
            self::assertSame([], $this->value($list), $list);
        }
        self::assertSame(200, $this->api($tokens, '/shows'));
        self::assertSame([], $this->value('items'));
        foreach (['/venues/'.$hidden->getId(), '/patches/'.$patch->getId(), '/patches/'.$patch->getId().'/revisions/1/file', '/shows/'.$show->getId(), '/attachments/'.$file->getId().'/file'] as $path) {
            self::assertSame(404, $this->api($tokens, $path), $path);
        }
    }

    /** A concert of others in the house. The app lists it at the venue by its title, like any performance. */
    public function testAnEventHasATitleAndIsNoShow(): void
    {
        $event = new Show($this->editor, $this->venue->getScope(), oneOff: true)->setTitle('Koncert godbe');
        $this->em()->persist($event);
        $this->performance($event, $this->venue);
        $tokens = $this->connect($this->editor);

        self::assertSame(200, $this->api($tokens, '/shows'));
        self::assertSame([], $this->value('items'));
        self::assertSame(200, $this->api($tokens, '/venues/'.$this->venue->getId()));
        self::assertSame(['id' => $event->getId()->toRfc4122(), 'title' => 'Koncert godbe', 'one_off' => true], $this->value('performances.0.show'));
        self::assertSame('2026-03-12', $this->value('performances.0.starts_on'));
        self::assertSame(200, $this->api($tokens, '/shows/'.$event->getId()));
        self::assertTrue($this->value('one_off'));
    }

    public function testListsGoOnWhereThePageBeforeEnded(): void
    {
        for ($i = 1; $i <= 101; ++$i) {
            $this->em()->persist(new Venue($this->editor, $this->venue->getScope())->setName(\sprintf('Oder %03d', $i <= 60 ? 1 : $i)));
            $this->em()->persist(new Show($this->editor, $this->venue->getScope())->setTitle(\sprintf('Predstava %03d', $i)));
        }
        $this->em()->flush();
        $tokens = $this->connect($this->editor);

        foreach (['venues' => 102, 'shows' => 101] as $list => $expected) {
            $ids = [];
            $cursor = '';
            $pages = 0;
            do {
                self::assertSame(200, $this->api($tokens, '/'.$list.'?cursor='.$cursor));
                $page = $this->value('items.*.id');
                self::assertIsArray($page);
                array_push($ids, ...array_filter($page, is_string(...)));
                $last = null === $this->value('next_cursor');
                $cursor = $last ? '' : $this->text('next_cursor');
                ++$pages;
            } while (!$last && $pages < 5);
            self::assertSame(3, $pages);
            self::assertCount($expected, array_unique($ids));
            self::assertCount($expected, $ids);
        }
    }

    public function testVenuesAreFoundByWordsAndByChange(): void
    {
        $this->venue($this->editor, 'sever', true, 'Škofjeloški oder');
        $gone = $this->venue($this->editor, 'sever', true, 'Zaprti oder');
        $gone->archive(new \DateTimeImmutable());
        $this->em()->flush();
        $this->db()->executeStatement("UPDATE venue SET updated_at = '2026-01-05 10:00:00' WHERE name = 'Gledališče Primer'");
        $tokens = $this->connect($this->editor);
        $names = function (string $query) use ($tokens): mixed {
            self::assertSame(200, $this->api($tokens, '/venues?'.$query), $query);

            return $this->value('items.*.name');
        };

        self::assertSame(['Škofjeloški oder'], $names('q=SKOFJE+oder'));
        self::assertSame([], $names('q=100%25'));
        self::assertSame(['Gledališče Primer', 'Škofjeloški oder'], $names(''));
        self::assertSame(['Gledališče Primer', 'Škofjeloški oder', 'Zaprti oder'], $names('updated_since=2026-01-05T11:00:00%2B01:00'));
        self::assertSame(['Škofjeloški oder', 'Zaprti oder'], $names('updated_since=2026-01-05T10:00:01Z'));
    }

    #[TestWith(['updated_since=vceraj'])]
    #[TestWith(['updated_since=2026-13-45T10:00:00Z'])]
    #[TestWith(['cursor=izmisljen'])]
    #[TestWith(['cursor=WyJhXHUwMDAwIiwiMDFhMmI4NzctMTJiMi03ZDdlLTgzZTYtZTRiMmRhMTk0MTIxIl0'])]
    #[TestWith(['q[]=x'])]
    public function testAWrongQuestionIsRefused(string $query): void
    {
        self::assertSame(400, $this->api($this->connect($this->editor), '/venues?'.$query));
        self::assertSame('urn:cug:problem:bad-request', $this->value('type'));
    }

    public function testProblemsAreInTheLanguageOfTheApp(): void
    {
        $tokens = $this->connect($this->editor);
        $path = '/venues/01a2b877-12b2-7d7e-83e6-e4b2da194121';
        foreach (['sl-SI,sl;q=0.9,en;q=0.8' => 'Ni najdeno.', 'en-GB' => 'Not found.', 'de' => 'Ni najdeno.'] as $language => $start) {
            self::assertSame(404, $this->api($tokens, $path, headers: ['Accept-Language' => $language]));
            self::assertStringStartsWith($start, $this->text('detail'), $language);
        }

        $this->client->request('GET', '/api/v1/ni-tega');
        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
        $this->client->request('PUT', '/api/v1/venues');
        self::assertResponseStatusCodeSame(405);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');
    }
}
