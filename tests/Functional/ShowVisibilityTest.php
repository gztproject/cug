<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;

/** Crews share venues and keep their shows to themselves, so neither may give the other away. */
final class ShowVisibilityTest extends AppTestCase
{
    private User $north;
    private User $south;
    private Venue $shared;

    protected function setUp(): void
    {
        parent::setUp();
        $this->north = $this->user('sever', ['sever' => CrewRole::Editor]);
        $this->south = $this->user('jug', ['jug' => CrewRole::Editor]);
        $this->shared = $this->venue($this->north, 'sever', true, 'Skupna dvorana');
    }

    public function testListsAndSearch(): void
    {
        $this->show($this->north, 'sever', true, 'Skupna predstava');
        $this->show($this->north, 'sever', false, 'Predstava ekipe');
        $this->show($this->north, null, false, 'Zasebna predstava');

        foreach ([
            [$this->north, ['Predstava ekipe', 'Skupna predstava', 'Zasebna predstava']],
            [$this->user('bor', ['sever' => CrewRole::Viewer]), ['Predstava ekipe', 'Skupna predstava']],
            [$this->south, ['Skupna predstava']],
            [$this->user('alma', admin: true), ['Skupna predstava']],
        ] as [$user, $expected]) {
            $this->signIn($user);
            foreach (['/shows', '/search?q=predstava'] as $path) {
                $titles = $this->get($path)->filter('main .row-title')->each(static fn ($node): string => $node->text());
                sort($titles);
                self::assertSame($expected, $titles, $user->getName().' '.$path);
            }
        }
    }

    /** At a shared venue another crew doesn't learn that a show played there, and nothing about it. */
    public function testASecretShowAtASharedVenue(): void
    {
        $secret = $this->show($this->north, 'sever', false, 'Skrivna predstava');
        $performance = $this->performance($secret, $this->shared, problems: 'Skrivna napaka');
        $file = $this->attachment($performance, $this->north, 'sever', true, 'Skrivni posnetek');
        $person = $this->contact($this->north, 'sever', true, $secret, 'Skupni Kontakt');
        $this->performance($this->show($this->north, 'sever', true, 'Skupna predstava'), $this->shared);

        $this->signIn($this->south);
        foreach (['/venues/'.$this->shared->getId(), '/contacts/'.$person->getId(), '/contacts/'.$person->getId().'/export', '/search?q=skrivna'] as $path) {
            $this->get($path);
            self::assertResponseIsSuccessful();
            $text = (string) $this->client->getResponse()->getContent();
            self::assertStringNotContainsString('Skrivna predstava', $text, $path);
            self::assertStringNotContainsString('Skrivna napaka', $text, $path);
        }
        self::assertSame(['Skupna predstava'], $this->get('/venues/'.$this->shared->getId())->filter('#shows .row-title')->each(static fn ($node): string => $node->text()));
        foreach (['/shows/'.$secret->getId(), '/performances/'.$performance->getId(), '/files/'.$file->getId(), '/files/'.$file->getId().'/1/download'] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    /** And at a shared show, not that it played at a venue they can't see. */
    public function testASharedShowAtASecretVenue(): void
    {
        $secret = $this->venue($this->north, 'sever', false, 'Skrivna dvorana');
        $show = $this->show($this->north, 'sever', true, 'Skupna predstava');
        $performance = $this->performance($show, $secret);
        $file = $this->attachment($performance, $this->north, 'sever', true, 'Skrivni posnetek');
        $this->performance($show, $this->shared);

        $this->signIn($this->south);
        $page = $this->get('/shows/'.$show->getId());
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Skriv', (string) $this->client->getResponse()->getContent());
        self::assertSame(['Skupna dvorana'], $page->filter('#performances .row-title')->each(static fn ($node): string => $node->text()));
        $this->get('/shows/'.$show->getId().'/files/new');
        self::assertStringNotContainsString('Skriv', (string) $this->client->getResponse()->getContent());
        foreach (['/performances/'.$performance->getId(), '/files/'.$file->getId(), '/files/'.$file->getId().'/1/download'] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(404, $path);
        }
    }

    public function testAnotherCrewEntersItsOwnShowAtASharedVenue(): void
    {
        $show = $this->show($this->south, 'jug', false, 'Predstava Juga');
        $this->signIn($this->south);
        $this->get('/shows/'.$show->getId().'/performances/new?venue='.$this->shared->getId());
        $this->submit('performance', ['startsOn' => '2026-05-02']);
        self::assertResponseStatusCodeSame(303);
        self::assertStringContainsString('Predstava Juga', $this->get('/venues/'.$this->shared->getId())->filter('#shows')->text());

        // Closing the venue would take that performance away from them.
        $this->signIn($this->north);
        self::assertStringNotContainsString('Predstava Juga', $this->get('/venues/'.$this->shared->getId())->filter('main')->text());
        $this->get('/venues/'.$this->shared->getId().'/edit');
        $this->submitWithout('venue', 'scope', 'everyone');
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->again($this->shared)->isVisibleToEveryone());
    }

    public function testAShowPlaysOnlyWhereItsKeepersCanSeeIt(): void
    {
        $crews = $this->venue($this->north, 'sever', false, 'Dvorana ekipe');
        $mine = $this->venue($this->north, null, false, 'Moja dvorana');
        $hidden = $this->venue($this->south, 'jug', false, 'Dvorana Juga');
        $show = $this->show($this->north, 'sever', false);
        $this->signIn($this->north);

        $page = $this->get('/shows/'.$show->getId().'/performances/new?venue='.$mine->getId());
        self::assertSelectorTextContains('.notice', 'Tega prizorišča ne vidijo vsi');
        self::assertSame(['Dvorana ekipe, Škofja Loka', 'Skupna dvorana, Škofja Loka'], \array_slice($page->filter('#performance_space option')->each(static fn ($node): string => $node->text()), 1));

        foreach ([$mine, $hidden] as $venue) {
            $this->get('/shows/'.$show->getId().'/performances/new');
            $this->submit('performance', ['startsOn' => '2026-05-02', 'space' => $venue->getActiveSpaces()[0]->getId()->toRfc4122()]);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame(0, $this->rows('performance'));

        self::assertStringNotContainsString('Izmišljena predstava', $this->get('/venues/'.$mine->getId().'/performances/new')->filter('main')->text());
        self::assertStringContainsString('Izmišljena predstava', $this->get('/venues/'.$crews->getId().'/performances/new')->filter('main')->text());
    }

    public function testAShowStaysSharedWhileOthersKeepSomethingThere(): void
    {
        $show = $this->show($this->north, 'sever', true);
        $this->contact($this->south, 'jug', false, $show, 'Oseba Juga');
        $this->signIn($this->north);
        self::assertStringNotContainsString('Oseba Juga', $this->get('/shows/'.$show->getId())->filter('main')->text());

        $this->get('/shows/'.$show->getId().'/edit');
        $this->submitWithout('show', 'scope', 'everyone');
        self::assertResponseStatusCodeSame(422);
        self::assertTrue($this->again($show)->isVisibleToEveryone());

        $this->get('/shows/'.$show->getId().'/edit');
        $this->submit('show', ['title' => 'Nov naslov']);
        self::assertResponseStatusCodeSame(303);
    }

    /** Somebody in two crews moves a show from one to the other. */
    public function testANewKeeperHasToSeeWhereTheShowPlayed(): void
    {
        $both = $this->user('bor', ['sever' => CrewRole::Editor, 'jug' => CrewRole::Editor]);
        $show = $this->show($both, 'sever', false);
        $performance = $this->performance($show, $this->venue($both, 'sever', false, 'Dvorana ekipe'));
        $this->signIn($both);
        $move = function () use ($show): void {
            $this->get('/shows/'.$show->getId().'/edit');
            $this->submit('show', ['scope' => ['keeper' => $this->crew('jug')->getId()->toRfc4122()]]);
        };

        $move();
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('ne vidi vseh prizorišč', $this->client->getCrawler()->filter('main')->text());
        self::assertSame('sever', $this->again($show)->getCrew()?->getSlug());

        $performance = $this->again($performance);
        $performance->setSpace($this->em()->find(Venue::class, $this->shared->getId())?->getActiveSpaces()[0]);
        $this->em()->flush();
        $move();
        self::assertResponseStatusCodeSame(303);
        self::assertSame('jug', $this->again($show)->getCrew()?->getSlug());
    }
}
