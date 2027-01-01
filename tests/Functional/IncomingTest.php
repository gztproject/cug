<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ExternalCalendar;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CalendarProblem;
use App\Enum\CrewRole;
use App\Incoming\CalendarSync;
use App\Tests\Support\FakeCalendars;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

/** Calendars that others share with the crew "sever", and what whoever leads it does with what is in them. */
final class IncomingTest extends AppTestCase
{
    use ClockSensitiveTrait;

    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();
        // Somebody who signs in now is still signed in then.
        $this->restartWith(['SESSION_LIFETIME' => '999999999']);
        self::mockTime('2031-03-01 12:00');
        $this->crew('sever')->setCalendarEnabled(true);
        $this->lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
    }

    // Adding one

    public function testAddingTheCalendarOfAShow(): void
    {
        $this->signIn($this->lead);
        $url = FakeCalendars::put('Nevihta 2031', $this->event('a', '20310314T193000', 'Nevihta', 'Izmišljeni dom, Izmišljena ulica 1, 8270 Krško, Slovenija'));
        $this->client->click($this->get('/calendar')->selectLink('Deljeni koledarji')->link());
        $this->client->click($this->client->getCrawler()->selectLink('Dodaj deljeni koledar')->link());
        $this->submit('external_calendar', ['address' => str_replace('https://', 'webcal://', $url), 'kind' => 'show']);
        self::assertResponseRedirects('/calendar/incoming');
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.incoming', 'Nevihta 2031');
        self::assertSelectorTextContains('.incoming', 'petek, 14. 3. 2031, 19:30');
        self::assertSelectorTextContains('.incoming-result', 'Izmišljeni dom, Krško');
        self::assertSame(0, $this->rows('performance') + $this->rows('show') + $this->rows('venue'), 'Nothing gets in by itself.');
        self::assertSame(['Nevihta 2031'], $this->column('SELECT name FROM external_calendar'));
        self::assertStringNotContainsString('1.1.1.1/Nev', (string) $this->client->getResponse()->getContent());

        $this->press($page, 'Potrdi');
        self::assertSelectorTextContains('.flash', 'Potrjeno');
        self::assertSame(['Nevihta 2031'], $this->column('SELECT title FROM show'));
        self::assertSame(['Izmišljeni dom|Izmišljena ulica 1|8270|Krško|SI'], $this->column("SELECT concat_ws('|', name, address, postal_code, city, country) FROM venue"));
        self::assertSame(['2031-03-14 19:30:00'], $this->column("SELECT concat_ws(' ', starts_on, start_time) FROM performance"));
        self::assertSame(1, $this->rows('external_calendar', 'show_id IS NOT NULL'), 'The next events are of the same show.');
        self::assertSelectorTextContains('.empty', 'Nič ne čaka');
    }

    #[TestWith(['Koledar', 'To ni spletni naslov'])]
    #[TestWith(['https://calendar.google.com/calendar/u/0/r', 'Skrivni naslov v obliki iCal'])]
    #[TestWith(['https://1.1.1.1/ni-ga.ics', 'ni več koledarja'])]
    #[TestWith(['https://1.1.1.1/zaprt.ics', 'ne pokaže brez prijave'])]
    #[TestWith(['https://1.1.1.1/pokvarjen.ics', 'se ne odziva'])]
    #[TestWith(['https://1.1.1.1/stran.ics', 'ampak nekaj drugega'])]
    #[TestWith(['https://1.1.1.1/velik.ics', 'prevelik'])]
    #[TestWith(['http://localhost/calendar/feed/abc.ics', 'iz CUG-a samega'])]
    #[TestWith(['http://127.0.0.1/a.ics', 'se ne odziva'])]
    #[TestWith(['http://192.168.1.10/a.ics', 'se ne odziva'])]
    #[TestWith(['http://[::1]/a.ics', 'se ne odziva'])]
    public function testAnAddressThatDoesNotWork(string $address, string $says): void
    {
        FakeCalendars::$files = ['https://1.1.1.1/zaprt.ics' => 403, 'https://1.1.1.1/pokvarjen.ics' => 500, 'https://1.1.1.1/stran.ics' => '<!doctype html><h1>Prijava</h1>', 'https://1.1.1.1/velik.ics' => str_repeat('x', 5_300_000)];
        $this->signIn($this->lead);
        $this->get('/calendar/sources/new/'.$this->crew('sever')->getId());
        $this->submit('external_calendar', ['address' => $address, 'kind' => 'crew']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-invalid', $says);
        self::assertSame(0, $this->rows('external_calendar'));
        self::assertSame(str_starts_with($address, 'https://1.1.1.1/'), [] !== FakeCalendars::$asked, 'Never our own network.');
    }

    public function testACalendarInOurOwnNetworkIfTheOperatorSaysSo(): void
    {
        $this->restartWith(['CALENDARS_ON_LOCAL_NETWORK' => 'true']);
        FakeCalendars::$files['https://calendar.google.com/calendar/ical/a%40group.calendar.google.com/public/basic.ics'] = 404;
        $this->signIn($this->again($this->lead));
        $this->get('/calendar/sources/new/'.$this->crew('sever')->getId());
        $this->submit('external_calendar', ['address' => 'https://calendar.google.com/calendar/embed?src=a%40group.calendar.google.com', 'kind' => 'crew']);
        self::assertSelectorTextContains('.field-invalid', 'ker ni javen');
        self::assertCount(1, FakeCalendars::$asked);
    }

    public function testChangingAndRemovingOne(): void
    {
        $url = FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'Krško'), $this->event('b', '20310315T193000', 'Nevihta', 'Izmišljeni dom, Krško'));
        $calendar = $this->sharedCalendar($this->lead, 'sever', $url);
        $this->signIn($this->lead);
        $this->press($this->get('/calendar/incoming'), 'Potrdi');
        self::assertSame(1, $this->rows('performance'));

        $page = $this->get('/calendar/sources/'.$calendar->getId().'/edit');
        self::assertSame('', (string) $page->filter('#external_calendar_address')->attr('value'), 'It is secret.');
        $this->submit('external_calendar', ['name' => 'Agencija']);
        self::assertResponseRedirects('/calendar/sources');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.rows', 'Agencija');

        $this->get('/calendar/sources/new/'.$this->crew('sever')->getId());
        $this->submit('external_calendar', ['address' => $url, 'kind' => 'crew']);
        self::assertSelectorTextContains('.field-invalid', 'Ta koledar je že dodan: Agencija.');

        $this->press($this->get('/calendar/sources'), 'Preberi zdaj');
        self::assertSelectorTextContains('.flash', 'Koledar je prebran.');
        $this->press($this->get('/calendar/sources/'.$calendar->getId().'/edit'), 'Odstrani koledar');
        self::assertSame([0, 0, 1], [$this->rows('external_calendar'), $this->rows('incoming_event'), $this->rows('performance')], 'What was confirmed stays.');
    }

    // Which show and where

    /** What the calendar of a crew says, and what is proposed for it: the show, the venue, and whether one click is enough. */
    #[TestWith(['Nevihta', 'Kulturni dom Izmislek, Izmišljena ulica 2, 8270 Krško, Slovenija', 'Nevihta', 'Kulturni dom Izmislek, Krško', true])]
    #[TestWith(['Predstava Nevihta', 'Dom kulture Izmislek, Krško', 'Nevihta', 'Kulturni dom Izmislek, Krško', true])]
    #[TestWith(['NEVIHTA (gostovanje)', 'krsko', 'Nevihta', 'Kulturni dom Izmislek, Krško edino v tem kraju', true])]
    #[TestWith(['Nevihta - Krško', '', 'Nevihta', 'Kulturni dom Izmislek, Krško edino v tem kraju', true])]
    #[TestWith(['Nevihta, Kulturni dom Izmislek', '', 'Nevihta', 'Kulturni dom Izmislek, Krško', true])]
    #[TestWith(['Nevihta', 'Mala dvorana, Krško', 'Nevihta', 'Kulturni dom Izmislek Drugo: Mala dvorana', true])]
    #[TestWith(['Nevihta', 'Kranj', 'Nevihta', 'Kranj: 2 prizorišči', false])]
    #[TestWith(['Nevihta', 'Drugi oder, Kranj', 'Nevihta', 'Drugi oder, Kranj', true])]
    #[TestWith(['Nevihta', 'Celje', 'Nevihta', 'Ni jasno', false])]
    #[TestWith(['Nevihta', '', 'Nevihta', 'Ni jasno', false])]
    #[TestWith(['Galeb – premiera Krško', '', 'Galeb novo', 'Kulturni dom Izmislek, Krško edino v tem kraju', true])]
    #[TestWith(['Dolga', 'Krško', 'Dolga pot domov', 'Kulturni dom Izmislek, Krško edino v tem kraju', true])]
    #[TestWith(['Južna', 'Krško', 'Južna novo', 'Kulturni dom Izmislek, Krško edino v tem kraju', true])]
    public function testWhatIsProposed(string $title, string $location, string $show, string $venue, bool $isReady): void
    {
        $this->places();
        $this->show($this->lead, 'sever', false, 'Dolga pot domov');
        $this->show($this->user('tine', ['jug' => CrewRole::Editor]), 'jug', true, 'Južna');
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', $title, $location)));
        $this->signIn($this->lead);
        $page = $this->get('/calendar/incoming');

        self::assertSame($show, $page->filter('.incoming-result dd')->first()->text());
        self::assertStringContainsString($venue, $page->filter('.incoming-result dd')->last()->text());
        self::assertCount($isReady || str_contains($venue, ': 2 ') ? 1 : 0, $page->filter('.incoming form[action$="/confirm"]'));
    }

    public function testChoosingAmongTheVenuesOfATown(): void
    {
        [, $first, $second] = $this->places();
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'KD, Kranj'), $this->event('b', '20310321T193000', 'Nevihta', 'KD, Kranj')));
        $this->signIn($this->lead);
        $page = $this->get('/calendar/incoming');
        $select = $page->filter('.incoming select')->first();
        self::assertSame(['Kranj: 2 prizorišči', $first->getName(), $second->getName(), 'Drugo: KD'], $select->filter('option')->each(static fn (Crawler $option): string => $option->text()));

        $form = $page->filter('.incoming form[action$="/confirm"]')->form();
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'space' => $this->venue($this->lead, null, false, 'Drugje')->getActiveSpaces()[0]->getId()->toRfc4122()]);
        self::assertResponseStatusCodeSame(400, 'Only one of those.');
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'space' => $second->getActiveSpaces()[0]->getId()->toRfc4122()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Potrjeno');
        self::assertSame($second->getName(), $this->only(Performance::class)->getVenue()?->getName());
        self::assertSelectorTextContains('.incoming-result', $second->getName());
        self::assertCount(0, $this->client->getCrawler()->filter('.incoming select'), 'What was chosen once is known from then on.');
    }

    public function testEditingBeforeConfirming(): void
    {
        $this->places();
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'KUD vaja?', 'Celje')."\nDESCRIPTION:Zbor ob 15.00\\, vhod zadaj."));
        $this->signIn($this->lead);
        $page = $this->get('/calendar/incoming');
        $page = $this->client->click($page->selectLink('Uredi in potrdi: KUD vaja?')->link());
        self::assertSame('Zbor ob 15.00, vhod zadaj.', $page->filter('#event_review_notes')->text());
        self::assertSame(['KUD vaja?', 'Celje'], [$page->filter('#event_review_newShow')->attr('value'), $page->filter('#event_review_newVenueCity')->attr('value')]);

        $this->submit('event_review', []);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.field-invalid', 'prizorišče');
        $this->submit('event_review', ['newShow' => 'Vaja z orkestrom', 'newVenue' => 'Dvorana Celje', 'callTime' => '15:00', 'startTime' => '20:00']);
        self::assertResponseRedirects('/calendar/incoming');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Potrjeno');
        $performance = $this->only(Performance::class);
        self::assertSame(['Vaja z orkestrom', 'Dvorana Celje', 'Celje', '15:00', '20:00'], [$performance->getShow()->getTitle(), $performance->getVenue()?->getName(), $performance->getVenue()?->getCity(), $performance->getCallTime()?->format('H:i'), $performance->getStartTime()?->format('H:i')]);
        self::assertSame(['sever', false], [$performance->getShow()->getCrew()?->getSlug(), $performance->getShow()->isVisibleToEveryone()]);

        $this->read();
        $this->get('/calendar/incoming');
        self::assertSelectorTextContains('.empty', 'Nič ne čaka', 'What was edited here is no change over there.');
    }

    public function testOneThatIsEnteredAlready(): void
    {
        [$venue] = $this->places();
        $show = $this->em()->getRepository(Show::class)->findOneBy(['title' => 'Nevihta']);
        \assert(null !== $show);
        $performance = $this->performance($show, $venue, '2031-03-14')->setNotes('Naš zapisek')->setCallTime(new \DateTimeImmutable('1970-01-01 15:00'));
        $this->em()->flush();
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'Krško')."\nDESCRIPTION:Njihov zapisek"));
        $this->signIn($this->lead);
        $page = $this->get('/calendar/incoming');
        self::assertSelectorTextContains('.incoming', 'Ta izvedba je že vpisana.');
        $this->press($page, 'Potrdi');

        self::assertSame(1, $this->rows('performance'));
        $performance = $this->again($performance);
        self::assertSame(['Naš zapisek', '15:00', '19:30'], [$performance->getNotes(), $performance->getCallTime()?->format('H:i'), $performance->getStartTime()?->format('H:i')], 'Only what was open is filled in.');
    }

    public function testConfirmingAllThatAreClear(): void
    {
        $this->places();
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja',
            $this->event('a', '20310314T193000', 'Nevihta', 'Kulturni dom Izmislek, Krško'),
            $this->event('b', '20310315T170000', 'Nevihta', 'Kulturni dom Izmislek, Krško'),
            $this->event('c', '20310315T200000', 'Nevihta', 'Kulturni dom Izmislek, Krško'),
            $this->event('d', '20310316T200000', 'Nevihta', 'Krško'),
            $this->event('e', '20310317T200000', 'Galeb', 'Kulturni dom Izmislek, Krško'),
        ));
        $this->signIn($this->lead);
        $this->press($this->get('/calendar/incoming'), 'Potrdi 3 jasne');
        self::assertSelectorTextContains('.flash', 'Potrjeni so 3 dogodki.');
        self::assertSame(['2031-03-14', '2031-03-15', '2031-03-15'], $this->column('SELECT starts_on::text FROM performance ORDER BY 1'), 'Also two on the same day.');
        self::assertCount(2, $this->client->getCrawler()->filter('.incoming > li'));
    }

    // Rejecting

    public function testRejecting(): void
    {
        $url = FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Zobar'), $this->event('b', '20310303T100000', 'Sestanek')."\nRRULE:FREQ=WEEKLY;COUNT=4");
        $this->sharedCalendar($this->lead, 'sever', $url);
        $this->signIn($this->lead);
        $page = $this->get('/calendar/incoming');
        self::assertCount(5, $page->filter('.incoming > li'));
        $this->press($page, 'Zavrni vse 4 take');
        self::assertSelectorTextContains('.flash', 'Zavrnjeni so 4 dogodki.');
        $this->press($this->client->getCrawler(), 'Zavrni');
        self::assertCount(5, $this->client->getCrawler()->filter('.incoming-rejected li'));

        FakeCalendars::put('gostovanja', $this->event('a', '20310318T193000', 'Zobar'), $this->event('b', '20310303T100000', 'Sestanek')."\nRRULE:FREQ=WEEKLY;COUNT=6");
        $this->read();
        self::assertSame(['new' => 0, 'rejected' => 7], ['new' => $this->rows('incoming_event', "state = 'new'"), 'rejected' => $this->rows('incoming_event', "state = 'rejected'")], 'Nobody asks again, not even about the next meeting.');

        $this->press($this->get('/calendar/incoming'), 'Vrni v pregled');
        self::assertCount(1, $this->client->getCrawler()->filter('.incoming > li'));
        self::assertSame(0, $this->rows('performance'));
    }

    // When the calendar changes

    public function testWhatChangesLaterWaitsAgain(): void
    {
        [$venue] = $this->places();
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'Krško')));
        $this->signIn($this->lead);
        $this->press($this->get('/calendar/incoming'), 'Potrdi');
        $performance = $this->only(Performance::class)->setNotes('Naš zapisek');
        $this->em()->flush();

        FakeCalendars::put('gostovanja', $this->event('a', '20310321T200000', 'Nevihta (prestavljeno)', 'Krško'));
        $this->read();
        self::assertSame('2031-03-14', $this->again($performance)->getStartsOn()?->format('Y-m-d'), 'Not by itself.');
        $page = $this->get('/calendar/incoming');
        self::assertSame(['Dan: 14. 3. 2031 → 21. 3. 2031', 'Od: 19:30 → 20:00'], $page->filter('.incoming-changes li')->each(static fn (Crawler $change): string => $change->text()));
        $this->press($page, 'Prevzemi spremembo');
        $performance = $this->again($performance);
        self::assertSame(['2031-03-21', '20:00', 'Naš zapisek', $venue->getName()], [$performance->getStartsOn()?->format('Y-m-d'), $performance->getStartTime()?->format('H:i'), $performance->getNotes(), $performance->getVenue()?->getName()]);

        FakeCalendars::put('gostovanja', $this->event('a', '20310322T200000', 'Nevihta', 'Krško'));
        $this->read();
        $this->press($this->get('/calendar/incoming'), 'Pusti, kot je');
        $this->read();
        self::assertCount(0, $this->get('/calendar/incoming')->filter('.incoming > li'), 'Decided.');
        self::assertSame('2031-03-21', $this->again($performance)->getStartsOn()?->format('Y-m-d'));
    }

    #[TestWith(['Arhiviraj izvedbo', true])]
    #[TestWith(['Pusti, kot je', false])]
    public function testWhatVanishes(string $button, bool $isArchived): void
    {
        $this->places();
        $event = $this->event('a', '20310314T193000', 'Nevihta', 'Krško');
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $event, $this->event('b', '20310315T193000', 'Nihče ne ve')));
        $this->signIn($this->lead);
        $this->press($this->get('/calendar/incoming'), 'Potrdi');
        FakeCalendars::put('gostovanja');
        $this->read();
        self::assertSame(1, $this->rows('incoming_event'), 'What nobody has decided about just goes.');
        self::assertFalse($this->only(Performance::class)->isArchived());

        $page = $this->get('/calendar/incoming');
        self::assertSelectorTextContains('.incoming-state', 'Tega v deljenem koledarju ni več.');
        $this->press($page, $button);
        self::assertSame($isArchived, $this->only(Performance::class)->isArchived());
        self::assertSelectorTextContains('.empty', 'Nič ne čaka');

        FakeCalendars::put('gostovanja', $event);
        $this->read();
        self::assertCount(1, $this->get('/calendar/incoming')->filter('.incoming > li'), 'Back again, so somebody is asked again.');
        self::assertCount($isArchived ? 0 : 1, $this->client->getCrawler()->filter('.incoming > li > .row-note:contains("že vpisana")'));
    }

    /** Whatever happened to the calendar in the meantime, nobody confirms something that they haven't seen. */
    public function testDecidingOnAnOldPage(): void
    {
        $this->places();
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'Krško'), $this->event('b', '20310316T193000', 'Nevihta', 'Krško')));
        $this->signIn($this->lead);
        $page = $this->get('/calendar/incoming');
        FakeCalendars::put('gostovanja', $this->event('a', '20310315T193000', 'Nevihta', 'Krško'));
        $this->read();

        $this->press($page, 'Potrdi');
        self::assertSelectorTextContains('.flash', 'Medtem se je nekaj spremenilo.');
        $this->client->submit($page->filter('.incoming form[action$="/confirm"]')->eq(1)->form());
        self::assertResponseStatusCodeSame(404, 'Gone from the calendar.');
        self::assertSame(0, $this->rows('performance'));
        $this->press($this->get('/calendar/incoming'), 'Potrdi');
        self::assertSame(1, $this->rows('performance'));
    }

    public function testACalendarThatCanNotBeRead(): void
    {
        $url = FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'Krško'));
        $calendar = $this->sharedCalendar($this->lead, 'sever', $url);
        $sync = static::getContainer()->get(CalendarSync::class);
        self::assertNull($sync->read($calendar));
        $contents = FakeCalendars::$files[$url];
        FakeCalendars::$files[$url] = 500;
        self::assertSame(CalendarProblem::Unreachable, $sync->read($calendar));
        self::assertSame(1, $this->rows('incoming_event'), 'It keeps what it had.');
        $this->signIn($this->lead);
        $this->get('/calendar/incoming');
        self::assertSelectorTextContains('.notice', 'Koledarja Gostovanja trenutno ni mogoče prebrati');

        $calendar = $this->only(ExternalCalendar::class);
        $sync = static::getContainer()->get(CalendarSync::class);
        FakeCalendars::$asked = [];
        $sync->readDue();
        self::assertSame([], FakeCalendars::$asked, 'Not every minute.');
        self::mockTime('+16 minutes');
        FakeCalendars::$files[$url] = $contents;
        $sync->readDue();
        self::assertSame([$url], FakeCalendars::$asked);
        self::assertNull($calendar->getProblem());

        $this->crew('sever')->setCalendarEnabled(false);
        $this->em()->flush();
        self::mockTime('+1 day');
        $sync->readDue();
        self::assertCount(1, FakeCalendars::$asked, 'Not for a crew that has turned its calendar off.');
        $this->get('/calendar/incoming');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheCrewStartsAtTheTimeOfTheEvent(): void
    {
        $this->places();
        $calendar = $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T140000', 'Nevihta', 'Krško')));
        $this->signIn($this->lead);
        $this->get('/calendar/sources/'.$calendar->getId().'/edit');
        $this->submit('external_calendar', ['startsWithCall' => '1']);
        self::assertResponseRedirects();
        $this->press($this->get('/calendar/incoming'), 'Potrdi');
        self::assertSame(['14:00:00'], $this->column('SELECT call_time::text FROM performance WHERE start_time IS NULL'));
    }

    /** The queue belongs to whoever leads the crew. */
    public function testWhereItShows(): void
    {
        $this->sharedCalendar($this->lead, 'sever', FakeCalendars::put('gostovanja', $this->event('a', '20310314T193000', 'Nevihta', 'Krško'), $this->event('b', '20310315T193000', 'Nevihta', 'Krško')));
        $editor = $this->user('eva', ['sever' => CrewRole::Editor, 'jug' => CrewRole::Administrator]);
        $this->signIn($this->lead);
        foreach (['/', '/calendar'] as $path) {
            self::assertSame('2 dogodka čakata na pregled', $this->get($path)->filter('a[href="/calendar/incoming"]')->text(), $path);
        }
        self::assertCount(1, $this->get('/crews/'.$this->crew('sever')->getId())->filter('a[href="/calendar/sources"]'));

        $this->client->getCookieJar()->clear();
        $this->signIn($editor);
        foreach (['/', '/calendar', '/crews/'.$this->crew('sever')->getId()] as $path) {
            self::assertCount(0, $this->get($path)->filter('a[href^="/calendar/incoming"], a[href^="/calendar/sources"]'), $path);
        }
    }

    /** @return array{Venue, Venue, Venue} one in Krško and two in Kranj, and there is the show "Nevihta" */
    private function places(): array
    {
        $this->show($this->lead, 'sever', false, 'Nevihta');
        $venues = [$this->venue($this->lead, 'sever', true, 'Kulturni dom Izmislek')->setCity('Krško'), $this->venue($this->lead, 'sever', true, 'Drugi oder')->setCity('Kranj'), $this->venue($this->lead, 'sever', true, 'Gledališče Primer')->setCity('Kranj')];
        $this->em()->flush();

        return $venues;
    }

    private function event(string $uid, string $start, string $title, string $location = ''): string
    {
        return "UID:$uid\nDTSTART:$start\nSUMMARY:".str_replace(',', '\\,', $title).('' === $location ? '' : "\nLOCATION:".str_replace(',', '\\,', $location));
    }

    /** The calendars are read again. */
    private function read(): void
    {
        $this->em()->clear();
        self::mockTime('+16 minutes');
        static::getContainer()->get(CalendarSync::class)->readDue();
        $this->em()->clear();
    }

    /** Presses the button and looks at the next page. */
    private function press(Crawler $page, string $button, int $which = 0): void
    {
        $found = $page->filter('button')->reduce(static fn (Crawler $one): bool => $button === trim(explode(':', $one->text())[0]));
        self::assertGreaterThan($which, \count($found), $button);
        $this->client->submit($found->eq($which)->form());
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function only(string $class): object
    {
        $this->em()->clear();
        $found = $this->em()->getRepository($class)->findAll();
        self::assertCount(1, $found);

        return $found[0];
    }
}
