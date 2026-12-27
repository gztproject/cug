<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;

/** Who sees which venues, contacts and files: on the pages, in the search and by direct address. */
final class VisibilityTest extends AppTestCase
{
    private User $north;
    private User $south;

    protected function setUp(): void
    {
        parent::setUp();
        $this->north = $this->user('north', ['north' => CrewRole::Editor]);
        $this->south = $this->user('south', ['south' => CrewRole::Editor]);
    }

    public function testVenues(): void
    {
        $this->venue($this->north, 'north', true, 'Shared Hall');
        $crewOnly = $this->venue($this->north, 'north', false, 'Crew Hall');
        $mine = $this->venue($this->north, null, false, 'Private Hall');
        $both = $this->user('both', ['north' => CrewRole::Viewer, 'south' => CrewRole::Editor]);

        foreach ([
            [$this->north, ['Crew Hall', 'Private Hall', 'Shared Hall']],
            [$both, ['Crew Hall', 'Shared Hall']],
            [$this->south, ['Shared Hall']],
        ] as [$user, $expected]) {
            $this->signIn($user);
            foreach (['/', '/search?q=hall'] as $path) {
                $page = $this->get($path);
                self::assertResponseIsSuccessful();
                $names = $page->filter('main .row-title')->each(static fn ($node): string => $node->text());
                sort($names);
                self::assertSame($expected, $names, $path);
            }
        }

        // The last one signed in is the other crew.
        foreach ([$crewOnly, $mine] as $venue) {
            foreach (['', '/something-changed', '/files/new', '/contacts/new', '/contacts/add'] as $page) {
                $this->get('/venues/'.$venue->getId().$page);
                self::assertResponseStatusCodeSame(404, $page);
            }
        }
    }

    public function testContactsAndFilesAtASharedVenue(): void
    {
        $venue = $this->venue($this->north, 'north', true, 'Shared Hall');
        $contacts = [
            'theirs' => $this->contact($this->north, 'north', false, $venue, 'Crew Contact'),
            'shared' => $this->contact($this->north, 'north', true, $venue, 'Shared Contact'),
        ];
        $files = [
            'theirs' => $this->attachment($venue, $this->north, 'north', false, 'Crew plan'),
            'shared' => $this->attachment($venue, $this->north, 'north', true, 'Shared plan'),
            // Another crew keeps its own file at a venue that isn't its own.
            'own' => $this->attachment($venue, $this->south, 'south', false, 'South plan'),
        ];

        $this->signIn($this->south);
        $page = $this->get('/venues/'.$venue->getId())->filter('main')->text();
        self::assertStringNotContainsString('Crew Contact', $page);
        self::assertStringContainsString('Shared Contact', $page);
        self::assertStringNotContainsString('Crew plan', $page);
        self::assertStringContainsString('Shared plan', $page);
        self::assertStringContainsString('South plan', $page);

        foreach (['/contacts/%s', '/contacts/%s/export'] as $path) {
            $this->get(\sprintf($path, $contacts['theirs']->getId()));
            self::assertResponseStatusCodeSame(404);
            $this->get(\sprintf($path, $contacts['shared']->getId()));
            self::assertResponseIsSuccessful();
        }
        foreach (['/files/%s', '/files/%s/1/download', '/files/%s/1/view'] as $path) {
            $this->get(\sprintf($path, $files['theirs']->getId()));
            self::assertResponseStatusCodeSame(404);
            $this->get(\sprintf($path, $files['shared']->getId()));
            self::assertResponseIsSuccessful();
        }
        self::assertStringNotContainsString('Crew Contact', $this->get('/contacts')->text());
        self::assertStringNotContainsString('Crew Contact', $this->get('/search?q=contact')->filter('main')->text());

        $this->signIn($this->north);
        self::assertStringNotContainsString('South plan', $this->get('/venues/'.$venue->getId())->filter('main')->text());
    }

    /** Otherwise the other crew would lose sight of its own contacts and files. */
    public function testAVenueStaysSharedWhileOthersKeepSomethingThere(): void
    {
        $venue = $this->venue($this->north, 'north', true);
        $file = $this->attachment($venue, $this->south, 'south', false);
        $this->signIn($this->north);

        $close = function () use ($venue): void {
            $this->get('/venues/'.$venue->getId().'/edit');
            $form = $this->client->getCrawler()->filter('form[name="venue"]')->form();
            $data = $form->getPhpValues();
            unset($data['venue']['scope']['everyone']);
            $this->client->request('POST', $form->getUri(), $data);
        };
        $close();
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->again($venue)->isVisibleToEveryone());

        $this->em()->remove($this->again($file));
        $this->em()->flush();
        $close();
        self::assertResponseStatusCodeSame(303);
        self::assertFalse($this->again($venue)->isVisibleToEveryone());
    }

    public function testSearchIgnoresAccentsAndCaseAndWantsEveryWord(): void
    {
        $venue = $this->venue($this->north, 'north', true, 'Kino Šiška');
        $this->equipment($venue, 'Spiider 100%');
        $this->contact($this->north, 'north', false, $venue, 'Žiga Čuk');
        $this->signIn($this->north);

        foreach ([
            'siska' => 1, 'ŠIŠKA' => 1, 'loka kino' => 1, 'kino maribor' => 0,
            'etc spiider' => 1, 'ziga cuk' => 1, '040000' => 0, '+38640000111' => 1,
            // Not wildcards.
            '100%' => 1, '%' => 1, '_' => 0, '' => 0, '   ' => 0,
        ] as $query => $count) {
            $page = $this->get('/search?q='.rawurlencode((string) $query));
            self::assertResponseIsSuccessful();
            self::assertCount($count, $page->filter('main .row-title'), 'Searching for "'.$query.'"');
        }
    }
}
