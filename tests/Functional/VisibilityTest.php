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
        $this->north = $this->user('sever', ['sever' => CrewRole::Editor]);
        $this->south = $this->user('jug', ['jug' => CrewRole::Editor]);
    }

    public function testVenues(): void
    {
        $this->venue($this->north, 'sever', true, 'Skupna dvorana');
        $crewOnly = $this->venue($this->north, 'sever', false, 'Dvorana ekipe');
        $mine = $this->venue($this->north, null, false, 'Zasebna dvorana');
        $both = $this->user('bor', ['sever' => CrewRole::Viewer, 'jug' => CrewRole::Editor]);

        foreach ([
            [$this->north, ['Dvorana ekipe', 'Skupna dvorana', 'Zasebna dvorana']],
            [$both, ['Dvorana ekipe', 'Skupna dvorana']],
            [$this->south, ['Skupna dvorana']],
        ] as [$user, $expected]) {
            $this->signIn($user);
            $suggested = $this->get('/search/suggestions?q=dvorana')->filter('[role=group] a > span:first-child')->each(static fn ($node): string => $node->text());
            sort($suggested);
            self::assertSame($expected, $suggested);
            foreach (['/venues', '/search?q=dvorana'] as $path) {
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
        $venue = $this->venue($this->north, 'sever', true, 'Skupna dvorana');
        $contacts = [
            'theirs' => $this->contact($this->north, 'sever', false, $venue, 'Kontakt Ekipe'),
            'shared' => $this->contact($this->north, 'sever', true, $venue, 'Skupni Kontakt'),
        ];
        $files = [
            'theirs' => $this->attachment($venue, $this->north, 'sever', false, 'Načrt ekipe'),
            'shared' => $this->attachment($venue, $this->north, 'sever', true, 'Skupni načrt'),
            // Another crew keeps its own file at a venue that isn't its own.
            'own' => $this->attachment($venue, $this->south, 'jug', false, 'Načrt Juga'),
        ];

        $this->signIn($this->south);
        $page = $this->get('/venues/'.$venue->getId())->filter('main')->text();
        self::assertStringNotContainsString('Kontakt Ekipe', $page);
        self::assertStringContainsString('Skupni Kontakt', $page);
        self::assertStringNotContainsString('Načrt ekipe', $page);
        self::assertStringContainsString('Skupni načrt', $page);
        self::assertStringContainsString('Načrt Juga', $page);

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
        self::assertStringNotContainsString('Kontakt Ekipe', $this->get('/contacts')->text());
        self::assertStringNotContainsString('Kontakt Ekipe', $this->get('/search?q=kontakt')->filter('main')->text());
        self::assertStringNotContainsString('Kontakt Ekipe', $this->get('/search/suggestions?q=kontakt')->text());

        $this->signIn($this->north);
        self::assertStringNotContainsString('Načrt Juga', $this->get('/venues/'.$venue->getId())->filter('main')->text());
    }

    /** Otherwise the other crew would lose sight of its own contacts and files. */
    public function testAVenueStaysSharedWhileOthersKeepSomethingThere(): void
    {
        $venue = $this->venue($this->north, 'sever', true);
        $file = $this->attachment($venue, $this->south, 'jug', false);
        $this->signIn($this->north);

        $close = function () use ($venue): void {
            $this->get('/venues/'.$venue->getId().'/edit');
            $this->submitWithout('venue', 'scope', 'everyone');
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

    /** A crew's contact at somebody's own venue was never seen by the crew, so it is no reason to refuse other changes. */
    public function testAPrivateVenueWithACrewsContactCanBeEdited(): void
    {
        $venue = $this->venue($this->north, null, false);
        $this->contact($this->north, 'sever', false, $venue);
        $this->signIn($this->north);

        $this->get('/venues/'.$venue->getId().'/edit');
        $this->submit('venue', ['name' => 'Novo ime']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame('Novo ime', $this->again($venue)->getName());
    }

    public function testSearchIgnoresAccentsAndCaseAndWantsEveryWord(): void
    {
        $venue = $this->venue($this->north, 'sever', true, 'Kino Šiška');
        $this->equipment($venue, 'Spiider 100%');
        $this->contact($this->north, 'sever', false, $venue, 'Žiga Čuk');
        $this->signIn($this->north);

        foreach ([
            // The venue, and who is there: its name also finds its contacts.
            'siska' => 2, 'ŠIŠKA' => 2, 'loka kino' => 1, 'kino maribor' => 0,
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
