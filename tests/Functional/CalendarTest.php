<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Calendar\SiteTime;
use App\Entity\CalendarLink;
use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Enum\PerformanceStatus;
use PHPUnit\Framework\Attributes\TestWith;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;

/** The calendar of the crew "sever". "jug" hasn't turned it on. */
final class CalendarTest extends AppTestCase
{
    private const string EMPTY = 'An iCalendar object must have at least 1 component.';

    private User $leader;
    private User $member;
    private Venue $venue;
    private Show $show;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crew('sever')->setCalendarEnabled(true);
        $this->leader = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->member = $this->user('vida', ['sever' => CrewRole::Viewer, 'jug' => CrewRole::Editor]);
        $this->venue = $this->venue($this->leader, 'sever', true);
        $this->show = $this->show($this->leader, 'sever', false, 'Nevihta; prvi del, znova');
    }

    public function testACrewTurnsItOnForItself(): void
    {
        $crew = $this->crew('jug');
        $shown = $this->performance($this->show($this->member, 'jug', true, 'Južna'), $this->venue, '2031-03-14');
        $crewOnly = $this->user('jan', ['jug' => CrewRole::Administrator]);
        $this->signIn($crewOnly);
        foreach (['/calendar', '/calendar/new', '/calendar/links', '/performances/'.$shown->getId().'/people'] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(404, $path);
        }
        foreach (['/crews/'.$crew->getId(), '/performances/'.$shown->getId(), '/shows/'.$shown->getShow()->getId().'/performances/new'] as $path) {
            $page = $this->get($path);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $page->filter('a[href*="/calendar"], #people, [name*="callTime"]'), $path);
        }

        $this->get('/crews/'.$crew->getId().'/edit');
        $this->submit('crew', ['calendarEnabled' => '1']);
        self::assertCount(3, $this->client->followRedirect()->filter('a[href^="/calendar"]'), 'In the menu, and with the shared calendars on the page.');
        $this->get('/calendar?month=2031-03');
        self::assertSelectorTextContains('.calendar', 'Južna');
        self::assertSelectorTextNotContains('.calendar', 'Nevihta', 'Of another crew.');
        self::assertCount(1, $this->get('/performances/'.$shown->getId())->filter('#people'));

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        $this->get('/crews/'.$crew->getId().'/edit');
        self::assertResponseStatusCodeSame(403, 'Only whoever leads it.');
    }

    public function testAMonth(): void
    {
        $this->performance($this->show, $this->venue, '2031-03-30', '2031-04-02');
        $timed = $this->performance($this->show($this->leader, 'sever', false, 'Večerna'), $this->venue, '2031-03-14');
        $timed->setCallTime($this->time('14:00'))->setStartTime($this->time('19:30'));
        $this->performance($this->show($this->leader, 'sever', false, 'Aprilska'), $this->venue, '2031-05-14');
        $this->performance($this->show($this->leader, 'sever', false, 'Odpovedana izvedba'), $this->venue, '2031-03-15')->archive($now = new \DateTimeImmutable());
        $cancelled = $this->show($this->leader, 'sever', false, 'Odpovedana predstava');
        $this->performance($cancelled, $this->venue, '2031-03-16');
        $this->performance($cancelled, $this->venue, '2021-03-16');
        $cancelled->archive($now);
        $this->performance($this->show($this->leader, null, false, 'Samo Anina'), $this->venue, '2031-03-17');
        $this->em()->flush();
        $this->signIn($this->leader);

        $page = $this->get('/calendar?month=2031-03');
        self::assertSame('Marec 2031', $page->filter('h1')->text());
        // From Monday, 24 February to Sunday, 6 April.
        self::assertCount(42, $page->filter('.calendar > li'));
        self::assertSame(
            ['2031-03-14' => ['Večerna'], '2031-03-30' => ['Nevihta; prvi del, znova'], '2031-03-31' => ['Nevihta; prvi del, znova'], '2031-04-01' => ['Nevihta; prvi del, znova'], '2031-04-02' => ['Nevihta; prvi del, znova']],
            $this->entries(),
        );
        self::assertStringContainsString('zbor 14:00, začetek 19:30', $page->filter('.calendar-entry')->text());
        self::assertStringContainsString('Nihče še ni razporejen', $page->filter('.calendar-entry')->text());
        // A run is told once. The days that follow only say that it goes on.
        self::assertSame(['Nevihta; prvi del, znova 2. dan od 4', 'Nevihta; prvi del, znova 3. dan od 4', 'Nevihta; prvi del, znova 4. dan od 4'], $page->filter('.calendar-entry.is-rest')->each(static fn ($entry): string => $entry->text()));
        self::assertStringContainsString('1. dan od 4 Gledališče Primer, Škofja Loka', $page->filter('.calendar-entry:not(.is-rest)')->eq(1)->text());
        self::assertCount(2, $page->filter('.calendar-entry [data-names]'), 'And who works is said once.');
        // What follows the month is listed below it, for phones, where the month is a list that would simply end.
        self::assertSame(['14. 5. sreda Aprilska Gledališče Primer, Škofja Loka'], $page->filter('.calendar-later li')->each(static fn ($row): string => $row->text()));

        // April begins on a Tuesday, so its page begins in the middle of that run, and says it in full there.
        $page = $this->get('/calendar?month=2031-04');
        self::assertStringContainsString('2. dan od 4 Gledališče Primer, Škofja Loka', $page->filter('.calendar-entry:not(.is-rest)')->first()->text());
        self::assertCount(2, $page->filter('.calendar-entry.is-rest'));

        $this->get('/calendar?month=2021-03');
        self::assertSame(['2021-03-16' => ['Odpovedana predstava']], $this->entries(), 'It did play then.');
        self::assertCount(0, $this->client->getCrawler()->filter('.calendar-later'), 'Nothing follows a month that is over.');
        foreach (['', '2031-13', 'x', '9999-01'] as $month) {
            self::assertCount(1, $this->get('/calendar?month='.$month)->filter('.is-today'), $month);
        }
    }

    /** On a phone the list begins with today, and a tick brings the past back. */
    public function testPastDaysOfThisMonthAreFolded(): void
    {
        $today = self::getContainer()->get(SiteTime::class)->today();
        // The page begins with the Monday of the week in which the month begins.
        $monday = $today->modify('first day of this month')->modify('monday this week');
        $this->performance($this->show, $this->venue, '2021-03-16');
        $past = $this->performance($this->show, $this->venue, $monday->format('Y-m-d'));
        $this->signIn($this->leader);
        self::assertCount($monday < $today ? 1 : 0, $this->get('/calendar')->filter('.calendar-past'));
        self::assertCount(0, $this->get('/calendar?month=2021-03')->filter('.calendar-past'), 'All of it is over.');

        $this->again($past)->archive($today);
        $this->em()->flush();
        self::assertCount(0, $this->get('/calendar')->filter('.calendar-past'), 'Nothing to fold.');
    }

    /** Other people's private venues stay private, also here. */
    public function testOnlyVenuesThatTheUserSees(): void
    {
        $hidden = $this->venue($this->leader, null, false, 'Skrito');
        $this->performance($this->show, $hidden, '2031-03-14');
        $this->signIn($this->member);
        $this->get('/calendar?month=2031-03');
        self::assertSame([], $this->entries());
    }

    public function testFilters(): void
    {
        $this->crew('jug')->setCalendarEnabled(true);
        $mine = $this->performance($this->show, $this->venue, '2031-03-14');
        $this->performance($this->show($this->leader, 'sever', false, 'Brez Vide'), $this->venue, '2031-03-15');
        $this->performance($this->show($this->member, 'jug', false, 'Južna'), $this->venue, '2031-03-16');
        $this->assign($mine, $this->member, 'Luč');
        $this->signIn($this->member);

        foreach (['' => 3, '&mine=1' => 1, '&crew='.$this->crew('sever')->getId() => 2, '&crew='.$this->crew('jug')->getId() => 1, '&mine=1&crew='.$this->crew('jug')->getId() => 0] as $filter => $count) {
            self::assertCount($count, $this->get('/calendar?month=2031-03'.$filter)->filter('.calendar-entry'), $filter);
        }
        $this->get('/calendar?crew='.$this->crew('zahod')->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testWhoeverLeadsTheCrewAssignsPeople(): void
    {
        $performance = $this->performance($this->show, $this->venue, '2031-03-14');
        $stranger = $this->user('tine', ['jug' => CrewRole::Editor]);
        $this->user('odsoten', ['sever' => CrewRole::Viewer])->setActive(false);
        $this->em()->flush();
        $path = '/performances/'.$performance->getId();
        $this->signIn($this->leader);
        $page = $this->get($path.'/people');
        self::assertSame(['Ana', 'Vida'], $page->filter('.field-checkbox label')->each(static fn ($label): string => $label->text()));
        $this->submit('form', [$this->member->getId()->toRfc4122() => ['works' => '1', 'task' => str_repeat('a', 81)]]);
        self::assertResponseStatusCodeSame(422);
        $this->submit('form', [$this->member->getId()->toRfc4122() => ['works' => '1', 'task' => 'Lučni pult'], $stranger->getId()->toRfc4122() => ['works' => '1']]);
        self::assertResponseStatusCodeSame(422, 'Only people of the crew.');
        self::assertSame(0, $this->rows('assignment'));

        $this->get($path.'/people');
        $this->submit('form', [$this->member->getId()->toRfc4122() => ['works' => '1', 'task' => 'Lučni pult'], $this->leader->getId()->toRfc4122() => ['works' => '1']]);
        self::assertResponseRedirects($path.'#people');
        $page = $this->client->followRedirect();
        self::assertSame(['Ana', 'Vida Čaka na odgovor'], $page->filter('#people .row-title')->each(static fn ($row): string => $row->text()), 'Whoever puts themselves there has said yes. Everybody else is asked.');
        self::assertSame(['', 'Lučni pult'], $page->filter('#people .row-detail')->each(static fn ($row): string => $row->text()));

        $this->get($path.'/people');
        $this->submit('form', [$this->member->getId()->toRfc4122() => ['task' => 'Ton']]);
        self::assertSame(2, $this->rows('assignment'));
        $this->get($path.'/people');
        $this->submitWithout('form', $this->leader->getId()->toRfc4122(), 'works');
        self::assertSame(1, $this->rows('assignment'));
        self::assertSame(['Ton'], $this->column('SELECT task FROM assignment'));

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        self::assertCount(0, $this->get($path)->filter('a[href$="/people"]'));
        $this->get($path.'/people');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAssigningFromTheCalendar(): void
    {
        $performance = $this->performance($this->show, $this->venue, '2031-03-30', '2031-04-01');
        $this->assign($performance, $this->member, 'Lučni pult');
        $stranger = $this->user('tine', ['jug' => CrewRole::Editor]);
        $this->signIn($this->leader);
        $page = $this->get('/calendar?month=2031-03');
        $entry = $page->filter('.calendar-entry')->first();
        self::assertSame('Razporedi ljudi: Vida', $entry->filter('a[href="/performances/'.$performance->getId().'/people"]')->text());
        self::assertSame([$this->member->getId()->toRfc4122() => ['name' => 'Vida', 'task' => 'Lučni pult', 'answer' => 'accepted', 'outside' => false]], json_decode((string) $entry->attr('data-working'), true));
        $menu = $page->filter('[data-controller="crew-menu"]');
        self::assertSame(
            [$this->crew('sever')->getId()->toRfc4122() => [$this->leader->getId()->toRfc4122() => ['name' => 'Ana', 'outside' => false], $this->member->getId()->toRfc4122() => ['name' => 'Vida', 'outside' => false]]],
            json_decode((string) $menu->attr('data-crew-menu-crews-value'), true),
        );

        $token = (string) $menu->attr('data-crew-menu-token-value');
        $set = function (User $user, array $fields) use ($performance): mixed {
            $this->client->request('POST', '/performances/'.$performance->getId().'/people/'.$user->getId(), $fields, server: ['HTTP_ACCEPT' => 'application/json']);
            $answer = json_decode((string) $this->client->getResponse()->getContent(), true);

            // What the menu shows; the rest is for the next time it opens.
            return \is_array($answer) ? array_intersect_key($answer, ['people' => 1, 'mine' => 1]) : $answer;
        };
        self::assertSame(['people' => 'Ana, Vida', 'mine' => true], $set($this->leader, ['_token' => $token, 'works' => '1']));
        self::assertSame(['people' => 'Ana, Vida', 'mine' => true], $set($this->leader, ['_token' => $token, 'works' => '1']), 'Twice is as good as once.');
        self::assertSame(['people' => 'Ana', 'mine' => true], $set($this->member, ['_token' => $token, 'works' => '0']));
        self::assertSame(['people' => 'Nihče še ni razporejen', 'mine' => false], $set($this->leader, ['_token' => $token, 'works' => '0']));
        self::assertSame(['people' => 'Vida (čaka)', 'mine' => false], $set($this->member, ['_token' => $token, 'works' => '1', 'task' => 'Lučni pult']), 'Somebody else is asked first.');
        self::assertSame(['Lučni pult'], $this->column('SELECT task FROM assignment'), 'After a slip, the task is back.');
        self::assertSame(['people' => 'Vida (ne more)', 'mine' => false], $set($this->member, ['_token' => $token, 'works' => '1', 'answer' => 'declined']), 'What a lead heard on the phone.');
        self::assertSame(['people' => 'Vida', 'mine' => false], $set($this->member, ['_token' => $token, 'works' => '1', 'answer' => 'accepted']));
        self::assertSame(['accepted '.$this->leader->getId()], $this->column("SELECT concat_ws(' ', answer, answered_by_id) FROM assignment"));

        $set($stranger, ['_token' => $token, 'works' => '1']);
        self::assertResponseStatusCodeSame(404, 'Only people of the crew.');
        $set($this->leader, ['works' => '1']);
        self::assertResponseRedirects('http://localhost/login', 302, 'Not without the token.');
        self::assertSame(1, $this->rows('assignment'));

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        $page = $this->get('/calendar?month=2031-03');
        self::assertCount(0, $page->filter('[data-controller="crew-menu"], .crew-menu, .calendar a[href$="/people"], [data-working]'), 'Only for whoever leads the crew.');
        self::assertStringContainsString('Vida', $page->filter('.calendar-entry')->text());
    }

    /** Who works is for the crew alone: not for others who see the show, and not for a crew that gets it later. */
    public function testOtherCrewsDoNotSeeWhoWorks(): void
    {
        $show = $this->show->setScope(new Scope($this->crew('sever'), true));
        $performance = $this->performance($show, $this->venue, '2031-03-14');
        $this->assign($performance, $this->leader, 'Luč');
        $other = $this->user('tine', ['jug' => CrewRole::Administrator]);
        $this->crew('jug')->setCalendarEnabled(true);
        $this->em()->flush();

        $this->signIn($other);
        $page = $this->get('/performances/'.$performance->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('#people'));
        $this->get('/performances/'.$performance->getId().'/people');
        self::assertResponseStatusCodeSame(403);

        $this->again($show)->setScope(new Scope($this->crew('jug'), true));
        $this->em()->flush();
        self::assertSame('Nihče še ni razporejen', $this->get('/performances/'.$performance->getId())->filter('#people .empty')->text());
        self::assertCount(0, $this->get('/performances/'.$performance->getId().'/people')->filter('label:contains("Ana")'));
        $this->get('/calendar?month=2031-03');
        self::assertSelectorTextContains('.calendar', 'Nihče še ni razporejen');
        self::assertSelectorTextNotContains('.calendar', 'Ana');
    }

    public function testSomebodyWhoLeft(): void
    {
        $performance = $this->performance($this->show, $this->venue, '2031-03-14');
        $this->assign($performance, $this->member, 'Luč');
        $token = $this->link($this->member);
        $membership = $this->member->getMembershipIn($this->crew('sever'));
        \assert(null !== $membership);
        $this->em()->remove($membership);
        $this->em()->flush();

        self::assertSame([], $this->events($token));
        $this->signIn($this->leader);
        self::assertSame('Vida Luč, ni več v ekipi', $this->get('/performances/'.$performance->getId())->filter('#people li > div')->text());
        $this->get('/performances/'.$performance->getId().'/people');
        $this->submitWithout('form', $this->member->getId()->toRfc4122(), 'works');
        self::assertSame(0, $this->rows('assignment'));
    }

    public function testTimesOfAPerformance(): void
    {
        $this->signIn($this->leader);
        $path = '/shows/'.$this->show->getId().'/performances/new';
        $good = ['space' => $this->venue->getActiveSpaces()[0]->getId()->toRfc4122(), 'startsOn' => '2031-03-14', 'callTime' => '14:00', 'startTime' => '19:30', 'endTime' => '01:15'];
        $this->get($path);
        $this->submit('performance', [...$good, 'startTime' => '13:59']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name=performance]', 'Začetek ne more biti pred zborom ekipe.');
        $this->submit('performance', $good);
        self::assertSame('Zbor 14:00, začetek 19:30, konec 01:15', $this->client->followRedirect()->filter('.lead')->text());
    }

    public function testFromTheCalendarToANewShow(): void
    {
        $this->show($this->leader, null, false, 'Samo Anina');
        $this->signIn($this->leader);
        $page = $this->get('/calendar/new');
        self::assertSame(['Nevihta; prvi del, znova'], $page->filter('.row-title')->each(static fn ($row): string => $row->text()));
        $this->client->click($page->selectLink('Dodaj predstavo')->link());
        $this->submit('show', ['title' => 'Nova predstava']);
        $show = $this->em()->getRepository(Show::class)->findOneBy(['title' => 'Nova predstava']);
        self::assertResponseRedirects('/shows/'.$show?->getId().'/performances/new');
    }

    public function testALinkForOneselfAndForTheCrew(): void
    {
        $mine = $this->performance($this->show, $this->venue, '2031-01-14')->setNotes('Zaupni zapisek')->setProblems('Zaupna težava');
        $mine->setCallTime($this->time('14:00'))->setStartTime($this->time('19:30'))->setEndTime($this->time('01:15'));
        $this->performance($this->show($this->leader, 'sever', false, 'Poletna'), $this->venue, '2031-07-14')->setStartTime($this->time('21:00'));
        $this->performance($this->show($this->leader, 'sever', false, 'Gostovanje'), $this->venue, '2031-08-01', '2031-08-03')->setStartTime($this->time('20:00'));
        $this->performance($this->show($this->leader, 'sever', false, 'Davna'), $this->venue, '2020-01-01');
        $this->assign($mine, $this->member, 'Lučni pult');
        $this->assign($mine, $this->leader, 'Vodja');
        $this->em()->flush();
        $this->signIn($this->member);

        $page = $this->get('/calendar/links');
        self::assertSame(['Moje delo', 'Vse, Ekipa Sever'], $page->filter('.row-title')->each(static fn ($row): string => $row->text()));
        $this->client->submit($page->filter('form[action="/calendar/links/new"]')->form());
        $url = (string) $this->client->followRedirect()->filter('#calendar-link')->attr('value');
        self::assertCount(0, $this->get('/calendar/links')->filter('#calendar-link'), 'Shown once.');
        $this->client->submit($this->client->getCrawler()->filter('form[action*="crew="]')->form());
        $crewUrl = (string) $this->client->followRedirect()->filter('#calendar-link')->attr('value');
        self::assertSame([64, 64], array_map(strlen(...), $this->column('SELECT token_hash FROM calendar_link')));

        $this->client->getCookieJar()->clear();
        $events = $this->events($url);
        self::assertCount(1, $events);
        $event = $events[0];
        self::assertSame(
            ['Nevihta; prvi del, znova', '20310114T130000Z', '20310115T001500Z', 'OPAQUE', 'Ekipa Sever'],
            [$event['SUMMARY'], $event['DTSTART'], $event['DTEND'], $event['TRANSP'], $event['CATEGORIES']],
            'Winter time, and an end after midnight.',
        );
        self::assertStringStartsWith('Gledališče Primer', $event['LOCATION']);
        self::assertSame("zbor 14:00, začetek 19:30, konec 01:15\nTvoja naloga: Lučni pult\nGledališče Izmislek\nhttp://localhost/performances/".$mine->getId(), $event['DESCRIPTION']);

        $events = $this->events($crewUrl);
        self::assertSame(['Nevihta; prvi del, znova', 'Poletna', 'Gostovanje'], array_column($events, 'SUMMARY'));
        self::assertSame(['20310714T190000Z', false], [$events[1]['DTSTART'], isset($events[1]['DTEND'])], 'Summer time, and no end that nobody entered.');
        self::assertSame(['DAY 20310801', 'DAY 20310804', 'TRANSPARENT'], [$events[2]['DTSTART'], $events[2]['DTEND'], $events[2]['TRANSP']], 'Whole days, up to the one after.');

        $contents = (string) $this->client->getResponse()->getContent();
        foreach (['Zaupn', 'Ana', 'Vodja', 'Vida', '@example.org'] as $private) {
            self::assertStringNotContainsString($private, str_replace("\r\n ", '', $contents), $private);
        }
    }

    /** A date that is only held, and one that is off: on the pages, and in the words that calendar programs know. */
    public function testOptionsAndCancelledDates(): void
    {
        $held = $this->performance($this->show, $this->venue, '2031-01-14');
        $off = $this->performance($this->show($this->leader, 'sever', false, 'Poletna'), $this->venue, '2031-01-20')->setStatus(PerformanceStatus::Cancelled);
        $this->assign($held, $this->member);
        $this->assign($off, $this->member);
        $this->em()->flush();
        $this->signIn($this->leader);

        $page = $this->get('/performances/'.$held->getId().'/edit');
        self::assertSame('confirmed', $page->filter('[name="performance[status]"][checked]')->attr('value'));
        $this->submit('performance', ['status' => 'option']);
        self::assertSame('Opcija Termin je rezerviran, a še ni dogovorjen.', $this->client->followRedirect()->filter('.status-line')->text());
        self::assertSame('Odpovedano Te izvedbe ne bo.', $this->get('/performances/'.$off->getId())->filter('.status-line')->text());

        $page = $this->get('/calendar?month=2031-01');
        self::assertSame('Opcija', $page->filter('.calendar-entry.is-option .calendar-status')->text());
        self::assertSame('Odpovedano', $page->filter('.calendar-entry.is-cancelled .calendar-status')->text());
        self::assertSame(['Nevihta; prvi del, znova Opcija', 'Poletna Odpovedano'], $this->get('/venues/'.$this->venue->getId())->filter('#shows .row-title')->each(static fn ($row): string => $row->text()));

        $this->signIn($this->member);
        $this->client->submit($this->get('/calendar/links')->filter('form[action="/calendar/links/new"]')->form());
        $url = (string) $this->client->followRedirect()->filter('#calendar-link')->attr('value');
        $this->client->getCookieJar()->clear();
        $events = $this->events($url);
        self::assertSame(['Opcija: Nevihta; prvi del, znova', 'Odpovedano: Poletna'], array_column($events, 'SUMMARY'));
        self::assertSame(['TENTATIVE', 'CANCELLED'], array_column($events, 'STATUS'));
        self::assertSame(['OPAQUE', 'TRANSPARENT'], array_column($events, 'TRANSP'), 'A date that is off keeps nobody busy.');
    }

    public function testHowALinkIsServed(): void
    {
        $this->performance($this->show, $this->venue, '2031-01-14');
        $token = $this->link($this->member, 'sever');
        $this->em()->flush();
        $this->client->request('GET', $token);
        $response = $this->client->getResponse();
        self::assertSame('text/calendar; charset=utf-8', $response->headers->get('Content-Type'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        self::assertSame([], $response->headers->getCookies());
        self::assertSame(1, $this->rows('calendar_link', 'last_read_at IS NOT NULL'));
        $this->client->request('GET', $token, server: ['HTTP_IF_NONE_MATCH' => (string) $response->headers->get('ETag')]);
        self::assertResponseStatusCodeSame(304);

        $this->em()->find(User::class, $this->member->getId())?->setLocale('en');
        $this->em()->flush();
        $this->client->request('GET', $token);
        self::assertStringContainsString('NAME:CUG: Ekipa Sever', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/calendar/feed/'.str_repeat('a', 43).'.ics');
        self::assertResponseStatusCodeSame(404);
    }

    #[TestWith(['module'])]
    #[TestWith(['account'])]
    #[TestWith(['membership'])]
    public function testALinkShowsNoMoreThanItsOwnerSees(string $what): void
    {
        $performance = $this->performance($this->show, $this->venue, '2031-01-14');
        $this->assign($performance, $this->member);
        $own = $this->link($this->member);
        $crew = $this->link($this->member, 'sever');
        self::assertCount(1, $this->events($own));
        self::assertCount(1, $this->events($crew));

        $member = $this->again($this->member);
        $membership = $member->getMembershipIn($this->crew('sever'));
        \assert(null !== $membership);
        match ($what) {
            'module' => $this->crew('sever')->setCalendarEnabled(false),
            'account' => $member->setActive(false),
            default => $this->em()->remove($membership),
        };
        $this->em()->flush();
        self::assertSame([], $this->events($own), 'Empty and not an error, so that the other calendar forgets it.');
        self::assertSame([], $this->events($crew));
    }

    public function testReplacingAndRemovingALink(): void
    {
        $old = $this->link($this->member);
        $foreign = $this->link($this->leader);
        $links = $this->em()->getRepository(CalendarLink::class);
        $foreignId = $links->findOneBy(['user' => $this->leader])?->getId();
        $this->signIn($this->member);
        $page = $this->get('/calendar/links');
        self::assertSelectorTextContains('.rows', 'Tvoj koledar je še ni prebral');
        $this->client->submit($page->filter('form[action="/calendar/links/new"]')->form());
        $new = (string) $this->client->followRedirect()->filter('#calendar-link')->attr('value');
        $this->client->request('GET', $old);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->events($new));

        $page = $this->get('/calendar/links');
        self::assertSelectorTextContains('.rows', 'Nazadnje prebrana');
        $remove = $page->filter('form[action$="/remove"]')->form();
        $this->client->request('POST', '/calendar/links/'.$foreignId.'/remove', $remove->getPhpValues());
        self::assertResponseStatusCodeSame(404);
        $this->client->submit($remove);
        self::assertResponseRedirects('/calendar/links');
        $this->client->request('GET', $new);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], $this->events($foreign), 'Still there.');
    }

    /** @return array<string, list<string>> titles by day */
    private function entries(): array
    {
        $entries = [];
        foreach ($this->client->getCrawler()->filter('.calendar > li') as $day) {
            $day = new \Symfony\Component\DomCrawler\Crawler($day);
            $titles = $day->filter('.calendar-entry strong')->each(static fn ($title): string => $title->text());
            if ([] !== $titles) {
                $entries[(string) $day->filter('time')->attr('datetime')] = $titles;
            }
        }

        return $entries;
    }

    private function assign(Performance $performance, User $user, ?string $task = null): void
    {
        $this->assignment($performance, $user, $task);
    }

    private function link(User $user, ?string $crew = null): string
    {
        $link = new CalendarLink($user, null === $crew ? null : $this->crew($crew));
        $token = $link->renew(new \DateTimeImmutable());
        $this->em()->persist($link);
        $this->em()->flush();

        return '/calendar/feed/'.$token.'.ics';
    }

    /** @return list<array<string, string>> the events of a file that keeps to the standard; "DAY" marks whole days */
    private function events(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $calendar = Reader::read((string) $this->client->getResponse()->getContent());
        self::assertInstanceOf(VCalendar::class, $calendar);
        // The standard wants something in every calendar, but an empty one is what other programs understand.
        $problems = [];
        foreach ($calendar->validate() as $problem) {
            self::assertIsArray($problem);
            $problems[] = $problem['message'];
        }
        self::assertSame([], array_values(array_filter($problems, static fn (mixed $problem): bool => self::EMPTY !== $problem)));

        $events = [];
        foreach ($calendar->getComponents() as $component) {
            self::assertInstanceOf(VEvent::class, $component);
            $event = [];
            foreach ($component->children() as $property) {
                self::assertInstanceOf(Property::class, $property);
                $kind = $property->offsetGet('VALUE');
                $event[(string) $property->name] = ($kind instanceof \Stringable && 'DATE' === (string) $kind ? 'DAY ' : '').$property;
            }
            $events[] = $event;
        }

        return $events;
    }

    private function time(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('1970-01-01 '.$time);
    }
}
