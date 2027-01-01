<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Incoming\CalendarSync;
use App\Tests\Support\FakeCalendars;
use Symfony\Component\DomCrawler\Crawler;

/** What happens once and isn't a show of the crew: a concert of others in the house. It is on the calendar, with the same page as a performance. */
final class EventTest extends AppTestCase
{
    use NewsTestTrait;

    private const string TITLE = 'Koncert godbe';

    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restartWith(['SESSION_LIFETIME' => '999999999', 'APP_TIMEZONE' => 'UTC']);
        self::mockTime('2031-03-01 12:00');
        $this->crew('sever')->setCalendarEnabled(true);
        $this->lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->show = $this->show($this->lead, 'sever', false, 'Nevihta');
        $this->venue = $this->venue($this->lead, 'sever', true);
        $this->signIn($this->lead);
    }

    public function testItIsEnteredFromTheCalendar(): void
    {
        $page = $this->get('/calendar');
        $page = $this->client->click($page->selectLink('Dodaj dogodek')->link());
        self::assertSame('Dodaj dogodek', $page->filter('h1')->text());
        $this->submit('performance', ['title' => '', 'space' => $this->space(), 'startsOn' => '14. 3. 2031']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->rows('show'));

        $this->submit('performance', ['title' => ' '.self::TITLE.' ', 'company' => 'Godba Primer', 'space' => $this->space(), 'startsOn' => '14. 3. 2031', 'startTime' => '19:30']);
        $performance = $this->em()->getRepository(Performance::class)->findOneBy([]);
        self::assertNotNull($performance);
        self::assertResponseRedirects('/performances/'.$performance->getId(), 303);
        $event = $performance->getShow();
        self::assertSame([self::TITLE, 'Godba Primer', true, 'Ekipa Sever'], [$event->getTitle(), $event->getCompany(), $event->isOneOff(), $event->getCrew()?->getName()]);

        $page = $this->client->followRedirect();
        self::assertSame(self::TITLE, $page->filter('h1')->text());
        self::assertSame('Koledar', $page->filter('.site-nav [aria-current]')->text());
        self::assertSame(['Gledališče Primer, 14. 3. 2031', 'Začetek 19:30'], $page->filter('.lead')->each(static fn (Crawler $line): string => $line->text()));
        self::assertSame('/calendar?month=2031-03', $page->filter('.crumb a')->attr('href'));

        $this->get('/performances/'.$performance->getId().'/edit');
        $this->submit('performance', ['title' => 'Koncert', 'startsOn' => '15. 3. 2031']);
        self::assertResponseStatusCodeSame(303);
        $performance = $this->again($performance);
        self::assertSame(['Koncert', '2031-03-15'], [$performance->getShow()->getTitle(), $performance->getStartsOn()?->format('Y-m-d')]);
    }

    public function testFromAVenueTheNextOneIsInTheSameHouse(): void
    {
        $page = $this->get('/venues/'.$this->venue->getId().'/performances/new');
        $this->client->click($page->selectLink('Dodaj dogodek')->link());
        $form = $this->client->getCrawler()->filter('button[name="save_and_add"]')->form(['performance[title]' => self::TITLE, 'performance[startsOn]' => '14. 3. 2031']);
        self::assertSame($this->space(), $form->getValues()['performance[space]']);
        $this->client->submit($form);

        self::assertResponseRedirects('/events/new?venue='.$this->venue->getId(), 303);
        self::assertStringContainsString(self::TITLE, $this->get('/venues/'.$this->venue->getId())->filter('#shows')->text());
    }

    /** Files, contacts and people are on its own page, because it has no other. */
    public function testItHasEverythingThatAPerformanceHas(): void
    {
        $performance = $this->event();
        $show = $performance->getShow();
        $path = '/performances/'.$performance->getId();
        $page = $this->get($path);
        self::assertSame(['Dodaj kontakt', 'Dodaj datoteke', 'Dodaj fotografije', 'Fotografiraj'], $page->filter('.missing .button-quiet')->each(static fn (Crawler $link): string => $link->text()));
        self::assertCount(1, $page->filter('#people a[href="'.$path.'/people"]'));

        $this->attachment($performance, $this->lead, 'sever', false, 'Rider godbe');
        $this->attachment($show, $this->lead, 'sever', false, 'Pogodba');
        $this->contact($this->lead, 'sever', false, $show, 'Vodja Godbe');
        $this->assignment($performance, $this->lead, 'Lučni pult');
        $this->em()->clear();
        $page = $this->get($path);
        self::assertStringContainsString('Rider godbe', $page->filter('#files')->text());
        self::assertStringContainsString('Pogodba', $page->filter('#files')->text());
        self::assertStringContainsString('Vodja Godbe', $page->filter('#contacts')->text());
        self::assertStringContainsString('Lučni pult', $page->filter('#people')->text());

        // Whatever leads to the show leads here.
        foreach (['' => $path, '/edit' => $path.'/edit'] as $from => $to) {
            $this->get('/shows/'.$show->getId().$from);
            self::assertResponseRedirects($to);
        }
        foreach (['/performances/new', '/performances/bulk'] as $none) {
            $this->get('/shows/'.$show->getId().$none);
            self::assertResponseStatusCodeSame(404, $none);
        }
        foreach (['/people', '/sheet', '/date.ics'] as $more) {
            $this->get($path.$more);
            self::assertResponseIsSuccessful($more);
        }
        $this->get('/shows/'.$show->getId().'/send');
        self::assertResponseIsSuccessful();
    }

    public function testItIsOnTheCalendarAndNotAmongTheShows(): void
    {
        $this->event();
        $entry = $this->get('/calendar?month=2031-03')->filter('.calendar-entry.is-event');
        self::assertStringContainsString(self::TITLE, $entry->text());
        self::assertStringContainsString('Enkraten dogodek, Godba Primer', $entry->text());

        foreach (['/shows', '/calendar/new', '/venues/'.$this->venue->getId().'/performances/new'] as $path) {
            $text = $this->get($path)->filter('main')->text();
            self::assertStringContainsString('Nevihta', $text, $path);
            self::assertStringNotContainsString(self::TITLE, $text, $path);
        }
        self::assertSame('Enkraten dogodek, Godba Primer', $this->get('/search?q=koncert')->filter('.row-detail')->text());
        self::assertStringContainsString(self::TITLE, $this->get('/search/suggestions?q=konc')->text());
    }

    public function testWhoeverKeepsItSeesWhereItIs(): void
    {
        $this->crew('jug');
        $this->lead = $this->user('eva', ['sever' => CrewRole::Editor, 'jug' => CrewRole::Editor]);
        $own = $this->venue($this->lead, 'jug', false, 'Skrita dvorana');
        $this->signIn($this->lead);
        $this->get('/events/new');
        $values = ['title' => self::TITLE, 'space' => $own->getActiveSpaces()[0]->getId()->toRfc4122(), 'startsOn' => '14. 3. 2031'];
        $page = $this->submit('performance', [...$values, 'scope' => ['keeper' => $this->crew('sever')->getId()->toRfc4122()]]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Skrbnik tega prizorišča ne vidi', $page->filter('main')->text());
        self::assertSame(0, $this->rows('performance'));
        $this->submit('performance', ['scope' => ['keeper' => $this->crew('jug')->getId()->toRfc4122()]]);
        self::assertResponseStatusCodeSame(303);

        // Shown to everyone, but where it is isn't, so there is nothing for others to find.
        $this->em()->createQuery('UPDATE '.Show::class.' s SET s.visibility = :all WHERE s.oneOff = true')->execute(['all' => 'everyone']);
        $performance = $this->em()->getRepository(Performance::class)->findOneBy([]);
        self::assertNotNull($performance);
        $this->signIn($this->user('tine', ['sever' => CrewRole::Editor]));
        foreach (['/performances/'.$performance->getId(), '/shows/'.$performance->getShow()->getId()] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(404, $path);
        }
        self::assertCount(0, $this->get('/search?q=koncert')->filter('main .row-link'));
    }

    public function testItGoesAsAWhole(): void
    {
        $performance = $this->event();
        $path = '/performances/'.$performance->getId();
        $this->client->submit($this->get($path)->filter('form[action$="/archive"]')->form());
        self::assertResponseRedirects($path);
        self::assertSame(1, $this->rows('show', 't.one_off AND t.archived_at IS NOT NULL'));
        self::assertStringContainsString(self::TITLE, $this->get('/shows?archived=1')->filter('main')->text(), 'The way back to it.');
        self::assertCount(0, $this->get('/calendar?month=2031-03')->filter('.calendar-entry'));
        $this->client->submit($this->get($path)->filter('form[action$="/restore"]')->form());
        self::assertSame(0, $this->rows('show', 't.archived_at IS NOT NULL'));

        $this->signInToAdminView($this->user('skrbnica', ['sever' => CrewRole::Editor], admin: true));
        $page = $this->get('/records/performance/'.$performance->getId().'/delete');
        self::assertStringContainsString('Dogodek se izbriše', $page->filter('main')->text());
        $this->client->submit($page->filter('main form')->form());
        self::assertResponseRedirects('/calendar?month=2031-03');
        self::assertSame([0, 1], [$this->rows('performance'), $this->rows('show')]);
    }

    public function testNothingIsLeftOfItWithoutItsVenue(): void
    {
        $this->event();
        $this->performance($this->em()->find(Show::class, $this->show->getId()) ?? $this->show, $this->em()->find(Venue::class, $this->venue->getId()) ?? $this->venue);
        $this->signInToAdminView($this->user('skrbnica', ['sever' => CrewRole::Editor], admin: true));
        $page = $this->get('/records/venue/'.$this->venue->getId().'/delete');
        $this->client->submit($page->filter('main form')->form(), ['confirm' => 'Gledališče Primer']);

        self::assertSame(0, $this->rows('performance'));
        self::assertSame(['Nevihta'], $this->column('SELECT title FROM show'));
    }

    public function testFromASharedCalendar(): void
    {
        $this->calendar(['20310314T193000' => self::TITLE]);
        $page = $this->get('/calendar/incoming');
        self::assertSame(self::TITLE.' novo', $page->filter('.incoming-result dd')->first()->text());
        $this->client->click($page->selectLink('Uredi in potrdi: '.self::TITLE)->link());
        $this->submit('event_review', ['newShow' => '', 'oneOff' => '1']);
        self::assertResponseStatusCodeSame(422);
        $this->submit('event_review', ['newShow' => self::TITLE, 'oneOff' => '1']);
        self::assertResponseRedirects('/calendar/incoming');
        self::assertSame([self::TITLE], $this->column('SELECT title FROM show WHERE one_off'));

        // The next one is an event of its own, and nobody has to say so again.
        $this->calendar(['20310314T193000' => self::TITLE, '20310321T193000' => self::TITLE]);
        self::assertSame(self::TITLE.' enkraten dogodek', $this->get('/calendar/incoming')->filter('.incoming-result dd')->first()->text());
        $this->client->submit($this->client->getCrawler()->filter('.incoming form[action$="/confirm"]')->form());
        self::assertSame(['2031-03-14', '2031-03-21'], $this->column('SELECT starts_on FROM performance p JOIN show s ON s.id = p.show_id WHERE s.one_off GROUP BY s.id, p.starts_on ORDER BY p.starts_on'));
        self::assertSame(2, $this->rows('show', 't.one_off'));
    }

    public function testAnEventThatIsEnteredAlready(): void
    {
        $this->event();
        $this->calendar(['20310314T193000' => self::TITLE]);
        $page = $this->get('/calendar/incoming');
        self::assertStringContainsString('Ta izvedba je že vpisana.', $page->filter('.incoming')->text());
        $page = $this->client->click($page->selectLink('Uredi in potrdi: '.self::TITLE)->link());
        self::assertCount(0, $page->filter('[name="event_review[oneOff]"]'), 'It is one already.');
        $this->submit('event_review', []);
        self::assertResponseRedirects('/calendar/incoming');

        self::assertSame(['19:30:00'], $this->column('SELECT start_time FROM performance'));
        self::assertSame(2, $this->rows('show'));
    }

    private function space(): string
    {
        return $this->venue->getActiveSpaces()[0]->getId()->toRfc4122();
    }

    private function event(): Performance
    {
        $show = new Show($this->lead, new Scope($this->crew('sever'), false), oneOff: true)->setTitle(self::TITLE)->setCompany('Godba Primer');
        $this->em()->persist($show);

        return $this->performance($show, $this->venue, '2031-03-14');
    }

    /** @param array<string, string> $events what the shared calendar says from now on, by when it begins */
    private function calendar(array $events): void
    {
        $url = FakeCalendars::put('hisa', ...array_map(static fn (string $start, string $title): string => "UID:$start\nDTSTART:$start\nSUMMARY:$title\nLOCATION:Gledališče Primer\\, Škofja Loka", array_keys($events), $events));
        $this->em()->clear();
        if (0 === $this->rows('external_calendar')) {
            $this->sharedCalendar($this->again($this->lead), 'sever', $url);
        } else {
            self::mockTime('+16 minutes');
            static::getContainer()->get(CalendarSync::class)->readDue();
        }
        $this->em()->clear();
        $this->signIn($this->again($this->lead));
    }
}
