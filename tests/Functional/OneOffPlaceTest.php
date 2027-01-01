<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Assignment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Answer;
use App\Enum\CrewRole;
use App\Incoming\CalendarSync;
use App\Tests\Support\FakeCalendars;
use App\Tests\Support\FakePushService;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\DomCrawler\Crawler;

/** Performances that aren't at a venue: somebody's garden, a square, a stage that stands for one evening. */
final class OneOffPlaceTest extends AppTestCase
{
    use NewsTestTrait;

    private const string PLACE = 'Vrt pri Primerovih';
    private const string ADDRESS = 'Izmišljena pot 3, 2250 Ptuj';

    private User $lead;

    protected function setUp(): void
    {
        parent::setUp();
        // Somebody who signs in now is still signed in then.
        $this->restartWith(['SESSION_LIFETIME' => '999999999', 'APP_TIMEZONE' => 'UTC', 'MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'CUG <cug@example.org>']);
        self::mockTime('2031-03-01 12:00');
        $this->crew('sever')->setCalendarEnabled(true);
        $this->lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->show = $this->show($this->lead, 'sever', false, 'Nevihta');
        $this->venue = $this->venue($this->lead, 'sever', true);
        $this->signIn($this->lead);
    }

    public function testItIsEnteredWithoutAVenue(): void
    {
        $page = $this->get('/shows/'.$this->show->getId().'/performances/new');
        self::assertNull($page->filter('form[name="performance"] details')->attr('open'), 'Out of the way, because most are at a venue.');
        $this->submit('performance', ['placeName' => ' '.self::PLACE.' ', 'placeAddress' => self::ADDRESS, 'startsOn' => '14. 3. 2031', 'callTime' => '14:00']);
        $performance = $this->em()->getRepository(Performance::class)->findOneBy([]);
        self::assertNotNull($performance);
        self::assertResponseRedirects('/performances/'.$performance->getId(), 303);
        self::assertSame([null, self::PLACE, self::ADDRESS], [$performance->getVenue(), $performance->getPlaceName(), $performance->getPlaceAddress()]);
        self::assertSame(1, $this->rows('venue'), 'None is added for it.');

        $page = $this->client->followRedirect();
        self::assertSame(self::PLACE.', 14. 3. 2031', $page->filter('h1')->text());
        self::assertSame(['Pot do tja', 'List za izvedbo', 'V moj koledar'], $page->filter('.reach-row a')->each(static fn (Crawler $link): string => $link->text()), 'Nothing that leads to a venue.');
        $way = $page->filter('a[data-controller="directions"]');
        self::assertSame(['https://www.openstreetmap.org/directions?to=Izmi%C5%A1ljena%20pot%203%2C%202250%20Ptuj', self::ADDRESS], [$way->attr('href'), $way->attr('data-directions-address-value')]);

        // It gets a venue after all.
        $page = $this->get('/performances/'.$performance->getId().'/edit');
        self::assertNotNull($page->filter('form[name="performance"] details')->attr('open'));
        $space = $this->venue->getActiveSpaces()[0]->getId()->toRfc4122();
        $page = $this->submit('performance', ['space' => $space]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Počisti eno ali drugo.', $page->filter('.field-invalid')->text());
        $this->submit('performance', ['space' => $space, 'placeName' => '', 'placeAddress' => '']);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(['Gledališče Primer', null, null], [$this->again($performance)->getVenue()?->getName(), $this->again($performance)->getPlaceName(), $this->again($performance)->getPlaceAddress()]);
    }

    /** @param array<string, string> $values */
    #[TestWith([[]])]
    #[TestWith([['placeAddress' => self::ADDRESS]])]
    #[TestWith([['placeName' => '   ']])]
    public function testItHasToSayWhere(array $values): void
    {
        $this->get('/shows/'.$this->show->getId().'/performances/new');
        $page = $this->submit('performance', ['startsOn' => '14. 3. 2031', ...$values]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Izberi prizorišče.', $page->filter('.field-invalid')->text());
        self::assertSame(0, $this->rows('performance'));
    }

    public function testEveryPageThatListsPerformancesHasIt(): void
    {
        $performance = $this->oneOff('2031-03-14');
        $this->oneOff('2030-03-14')->setProblems('Agregat je bil prešibak.');
        $this->assignment($performance, $this->lead, 'Lučni pult');
        $this->assignment($performance, $this->user('vida', ['sever' => CrewRole::Viewer]), null, Answer::Asked);
        $this->attachment($performance, $this->lead, 'sever', false, 'Skica vrta');
        $this->em()->clear();

        $page = $this->get('/');
        self::assertResponseIsSuccessful();
        self::assertSame(self::PLACE.', '.self::ADDRESS, $page->filter('.next-where')->text());
        self::assertCount(1, $page->filter('.next a[data-controller="directions"]'));
        self::assertStringContainsString('Nevihta, '.self::PLACE, $page->filter('#chase')->text(), 'Vida hasn\'t answered.');

        foreach ([
            '/calendar?month=2031-03' => '.calendar-entry',
            '/shows' => '.row-note',
            '/shows/'.$this->show->getId() => '#performances .agenda',
            '/performances/'.$performance->getId() => 'h1',
            '/performances/'.$performance->getId().'/people' => '.crumb',
            '/performances/'.$performance->getId().'/sheet' => '.sheet-venue',
            '/shows/'.$this->show->getId().'/send' => 'main',
        ] as $path => $where) {
            $page = $this->get($path);
            self::assertResponseIsSuccessful($path);
            if (!str_ends_with($path, '/send')) {
                self::assertStringContainsString(self::PLACE, $page->filter($where)->text(), $path);
            }
        }
        self::assertStringContainsString(self::ADDRESS, $this->get('/shows/'.$this->show->getId())->filter('#performances .rows.dated')->text());

        $sheet = $this->get('/performances/'.$performance->getId().'/sheet');
        self::assertSame(['people'], $sheet->filter('.sheet-tools input[type="checkbox"]')->each(static fn (Crawler $box): string => (string) $box->attr('value')), 'The rest is about a venue.');
        self::assertSame(self::ADDRESS, $sheet->filter('.sheet address')->text());

        $this->get('/performances/'.$performance->getId().'/date.ics');
        self::assertStringContainsString('LOCATION:'.self::PLACE.'\, Izmišljena pot 3\, 2250 Ptuj', str_replace("\r\n ", '', (string) $this->client->getResponse()->getContent()));

        // A place that is no venue has no result of its own.
        $found = $this->get('/search?q=primerovih')->filter('main')->text();
        self::assertStringContainsString('14. 3. 2031', $found);
        self::assertStringContainsString('Skica vrta', $found);
        self::assertStringContainsString('14. 3. 2031', $this->get('/search?q=izmisljena+pot')->filter('main')->text());
    }

    /** It is part of the show, so there is no venue that could hide it or show it to anybody else. */
    public function testWhoeverSeesTheShowSeesIt(): void
    {
        $shared = $this->oneOff('2031-03-14', $this->show($this->lead, 'sever', true, 'Skupna'));
        $own = $this->oneOff('2031-03-15');
        $file = $this->attachment($shared, $this->lead, 'sever', true, 'Skica vrta');
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        self::assertStringContainsString(self::PLACE, $this->get('/performances/'.$shared->getId())->filter('h1')->text());
        $this->get('/files/'.$file->getId());
        self::assertResponseIsSuccessful();
        $this->get('/performances/'.$shared->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
        $this->get('/performances/'.$own->getId());
        self::assertResponseStatusCodeSame(404);
        $found = $this->get('/search?q=primerovih')->filter('main')->text();
        self::assertStringContainsString('14. 3. 2031', $found);
        self::assertStringNotContainsString('15. 3. 2031', $found);

        // The show can go to anybody, because nobody would lose sight of this.
        $this->signIn($this->again($this->lead));
        $this->get('/shows/'.$this->show->getId().'/edit');
        $this->submit('show', ['title' => 'Nevihta 2']);
        self::assertResponseStatusCodeSame(303);
    }

    public function testWhoeverWorksThereHearsThatItMoved(): void
    {
        $member = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->device($member, 'vidin');
        $performance = $this->oneOff('2031-03-14');
        static::getContainer()->get('security.token_storage')->setToken(null);
        $member = $this->em()->find(User::class, $member->getId());
        self::assertNotNull($member);
        $this->em()->persist(new Assignment($performance, $this->crew('sever'), $member));
        $this->em()->flush();
        $this->tasks('+3 minutes');
        self::assertSame(['14. 3. 2031, '.self::PLACE], array_column(FakePushService::shown(), 'text'));

        $this->signIn($this->again($this->lead));
        $this->get('/performances/'.$performance->getId().'/edit');
        $this->submit('performance', ['placeName' => 'Grajski trg']);
        self::assertResponseStatusCodeSame(303);
        $this->tasks('+3 minutes');
        self::assertSame(["14. 3. 2031, Grajski trg\nNovo: prizorišče"], array_column(FakePushService::shown(), 'text'));
    }

    public function testFromASharedCalendar(): void
    {
        $this->calendar('20310314T193000', 'Grajski trg, Izmišljena pot 3, 2250 Ptuj');
        $page = $this->get('/calendar/incoming');
        $this->client->click($page->selectLink('Uredi in potrdi: Nevihta')->link());
        $this->submit('event_review', ['once' => '1']);
        self::assertResponseRedirects('/calendar/incoming');
        self::assertSame(['Grajski trg, Ptuj|'.self::ADDRESS], $this->column("SELECT concat_ws('|', place_name, place_address) FROM performance WHERE space_id IS NULL"));
        self::assertSame(1, $this->rows('venue'));

        // A new time over there makes no venue of it either, and the town's only venue isn't taken for it.
        $this->em()->persist($this->venue($this->again($this->lead), 'sever', true, 'Dom Ptuj')->setCity('Ptuj'));
        $this->em()->flush();
        $this->calendar('20310314T200000', 'Grajski trg, Izmišljena pot 3, 2250 Ptuj');
        self::assertSame('Grajski trg, Ptuj samo za enkrat', $this->get('/calendar/incoming')->filter('.incoming-result dd')->eq(1)->text());
        $this->confirm('Prevzemi spremembo');
        self::assertSame(['20:00:00|Grajski trg, Ptuj|'.self::ADDRESS], $this->column("SELECT concat_ws('|', start_time, place_name, place_address) FROM performance"));

        // Moved to somewhere else that isn't known.
        $this->calendar('20310314T200000', 'Mestni park, Celje');
        $this->confirm('Prevzemi spremembo');
        self::assertSame(['Mestni park, Celje|-'], $this->column("SELECT concat_ws('|', place_name, coalesce(place_address, '-')) FROM performance"));
        self::assertSame(2, $this->rows('venue'));

        // And to a venue.
        $this->calendar('20310314T200000', 'Dom Ptuj, Ptuj');
        $this->confirm('Prevzemi spremembo');
        self::assertSame(['Dom Ptuj'], $this->column('SELECT v.name FROM performance p JOIN space s ON s.id = p.space_id JOIN venue v ON v.id = s.venue_id WHERE p.place_name IS NULL AND p.place_address IS NULL'));
    }

    /** With an only venue in the town, and one that somebody entered by hand before the calendar was read. */
    public function testAnEventThatIsEnteredAlready(): void
    {
        $this->oneOff('2031-03-14');
        $this->calendar('20310314T193000', 'Grajski trg, Ptuj');
        self::assertSame(self::PLACE.' samo za enkrat', $this->get('/calendar/incoming')->filter('.incoming-result dd')->eq(1)->text());
        $this->confirm('Potrdi');

        self::assertSame([self::PLACE.'|'.self::ADDRESS.'|19:30:00'], $this->column("SELECT concat_ws('|', place_name, place_address, start_time) FROM performance"));
        self::assertSame(1, $this->rows('venue'));
    }

    private function oneOff(string $day, ?Show $show = null): Performance
    {
        $performance = new Performance($show ?? $this->em()->find(Show::class, $this->show->getId()) ?? $this->show)
            ->setPlaceName(self::PLACE)->setPlaceAddress(self::ADDRESS)->setStartsOn(new \DateTimeImmutable($day));
        $this->em()->persist($performance);
        $this->em()->flush();

        return $performance;
    }

    /** What the shared calendar says from now on. */
    private function calendar(string $start, string $where): void
    {
        $url = FakeCalendars::put('gostovanja', "UID:a\nDTSTART:$start\nSUMMARY:Nevihta\nLOCATION:".str_replace(',', '\\,', $where));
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

    private function confirm(string $button): void
    {
        $this->client->submit($this->get('/calendar/incoming')->filter('.incoming form[action$="/confirm"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'Potrjeno', $button);
    }
}
