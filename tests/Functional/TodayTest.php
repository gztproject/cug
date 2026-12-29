<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueFeedback;
use App\Enum\CrewRole;
use App\Enum\PerformanceStatus;
use App\Repository\PerformanceRepository;
use Doctrine\ORM\PersistentCollection;

final class TodayTest extends AppTestCase
{
    private User $leader;
    private User $member;
    private Venue $venue;
    private Show $show;

    protected function setUp(): void
    {
        parent::setUp();
        $this->leader = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->member = $this->user('vida', ['sever' => CrewRole::Viewer, 'jug' => CrewRole::Editor]);
        $this->venue = $this->venue($this->leader, 'sever', true);
        $this->show = $this->show($this->leader, 'sever', false, 'Nevihta');
    }

    public function testWhereTheCrewIsNext(): void
    {
        $this->contact($this->leader, 'sever', false, $this->venue)->setPhone('+386 1 000 00 00');
        $this->performance($this->show, $this->venue, $this->day(-1));
        $next = $this->performance($this->show, $this->venue, $this->day(1));
        $next->setCallTime($this->time('14:00'))->setStartTime($this->time('19:30'));
        $this->performance($this->show, $this->venue, $this->day(9));
        $this->at($this->venue, 46.0569, 14.5058);
        $this->em()->persist(new Assignment($next, $this->crew('sever'), $this->member));
        $this->em()->flush();
        $this->signIn($this->member);

        $page = $this->get('/')->filter('.next');
        self::assertStringContainsString('Jutri', $page->filter('.next-when')->text());
        self::assertSame('/performances/'.$next->getId(), $page->filter('h2 a')->attr('href'));
        self::assertStringContainsString('Gledališče Primer', $page->filter('.next-where')->text());
        self::assertStringContainsString('to=46.0569%2C14.5058', (string) $page->filter('.button-primary')->attr('href'));
        self::assertSame('tel:+38610000000', $page->filter('a[href^="tel:"]')->attr('href'));
        self::assertCount(0, $page->filter('.next-times, .next-people'), 'Times and people belong to the calendar.');
        self::assertCount(1, $this->client->getCrawler()->filter('.agenda li'));

        $this->crew('sever')->setCalendarEnabled(true);
        $this->em()->flush();
        $page = $this->get('/')->filter('.next');
        self::assertSame(['14:00', '19:30'], $page->filter('.next-times dd')->each(static fn ($time): string => $time->text()));
        self::assertStringContainsString($this->member->getName(), $page->filter('.next-people')->text());
    }

    /** Where the crew is tomorrow is of little use to somebody who works on Friday. */
    public function testWhereIWorkComesFirst(): void
    {
        $crewOnly = $this->performance($this->show, $this->venue, $this->day(1));
        $off = $this->performance($this->show, $this->venue, $this->day(2))->setStatus(PerformanceStatus::Cancelled);
        $mine = $this->performance($this->show, $this->venue, $this->day(5))->setStatus(PerformanceStatus::Option);
        $this->em()->persist(new Assignment($crewOnly, $this->crew('sever'), $this->leader));
        $this->em()->persist(new Assignment($off, $this->crew('sever'), $this->member, 'Lučni pult'));
        $this->em()->persist(new Assignment($mine, $this->crew('sever'), $this->member, 'Sledilec'));
        $this->em()->flush();
        $this->signIn($this->member);

        $page = $this->get('/');
        self::assertSame('/performances/'.$crewOnly->getId(), $page->filter('.next h2 a')->attr('href'), 'Without the calendar nobody is assigned anywhere.');
        self::assertCount(0, $page->filter('.next-kind, .next-task'));

        $this->crew('sever')->setCalendarEnabled(true);
        $this->em()->flush();
        $page = $this->get('/');
        self::assertSame('/performances/'.$mine->getId(), $page->filter('.next.is-mine h2 a')->attr('href'), 'Not the one that is off.');
        self::assertSame('Tu delaš', $page->filter('.next-kind')->text());
        self::assertSame('Tvoja naloga: Sledilec', $page->filter('.next-task')->text());
        self::assertSame('Opcija Termin je rezerviran, a še ni dogovorjen.', $page->filter('.next .tag-option')->closest('p')?->text());
        self::assertSame(['/performances/'.$crewOnly->getId(), '/performances/'.$off->getId()], $page->filter('.agenda a')->each(static fn ($row): string => (string) $row->attr('href')));
        self::assertSame('Odpovedano', $page->filter('.agenda .is-cancelled .tag')->text());

        $this->signIn($this->user('jan', ['sever' => CrewRole::Viewer]));
        $page = $this->get('/');
        self::assertSame('/performances/'.$crewOnly->getId(), $page->filter('.next h2 a')->attr('href'));
        self::assertCount(0, $page->filter('.next.is-mine'));
        self::assertSame('Naslednja izvedba ekipe, ti nisi razporejen', $page->filter('.next-kind')->text());
    }

    /** What went wrong there before is otherwise only at the venue, far down among the past dates. */
    public function testWhatWentWrongThereLastTime(): void
    {
        $this->performance($this->show, $this->venue, $this->day(-400), problems: 'Dimnik ni vlekel.');
        $last = $this->performance($this->show, $this->venue, $this->day(-30), problems: 'Zavesa se je zataknila.');
        $this->performance($this->show, $this->venue, $this->day(-10));
        $hidden = $this->show($this->user('jan', ['jug' => CrewRole::Editor]), 'zahod', false, 'Tuja');
        $this->performance($hidden, $this->venue, $this->day(-5), problems: 'Tega ne vidi.');
        $next = $this->performance($this->show, $this->venue, $this->day(3));
        $this->signIn($this->member);

        $note = $this->get('/')->filter('.next .last-time');
        self::assertStringContainsString('Zadnjič tukaj', $note->text());
        self::assertStringContainsString('Zavesa se je zataknila.', $note->text());
        self::assertSame('/performances/'.$last->getId(), $note->filter('a')->attr('href'));

        self::assertStringContainsString('Zavesa se je zataknila.', $this->get('/performances/'.$next->getId())->filter('.last-time')->text());
        self::assertCount(0, $this->get('/performances/'.$last->getId())->filter('.last-time'), 'A date that is over has its own note. What came before it is no longer news.');

        // What somebody else's show noted is theirs.
        $this->em()->getConnection()->executeStatement("UPDATE performance SET problems = NULL WHERE problems <> 'Tega ne vidi.'");
        self::assertCount(0, $this->get('/')->filter('.last-time'));
    }

    public function testARunThatHasBegunIsToday(): void
    {
        $this->performance($this->show, $this->venue, $this->day(-2), $this->day(2));
        $this->signIn($this->member);
        self::assertStringStartsWith('Danes', $this->get('/')->filter('.next-when')->text());
    }

    /** What others share is for reading. One doesn't have to be there. */
    public function testOnlyWhatOnesOwnCrewsHaveOn(): void
    {
        $other = $this->user('jan', ['jug' => CrewRole::Editor]);
        $this->performance($this->show($other, 'jug', true, 'Tuja, a vidna'), $this->venue, $this->day(1));
        $this->performance($this->show($this->leader, null, false, 'Samo moja'), $this->venue, $this->day(2));
        $cancelled = $this->show($this->leader, 'sever', false, 'Odpovedana');
        $this->performance($cancelled, $this->venue, $this->day(1));
        $cancelled->archive(new \DateTimeImmutable());
        $this->performance($this->show, $this->venue, $this->day(1))->archive(new \DateTimeImmutable());
        $this->em()->flush();
        $this->signIn($this->leader);

        $page = $this->get('/')->filter('main')->text();
        self::assertStringContainsString('Samo moja', $page);
        foreach (['Tuja', 'Odpovedana', 'Nevihta'] as $absent) {
            self::assertStringNotContainsString($absent, $page);
        }

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        $page = $this->get('/')->filter('main')->text();
        self::assertStringContainsString('Tuja', $page, 'A member of that crew.');
        self::assertStringNotContainsString('Samo moja', $page);
    }

    public function testAVenueThatIsHiddenStaysHidden(): void
    {
        $this->performance($this->show, $this->venue($this->leader, null, false, 'Skrito'), $this->day(1));
        $this->signIn($this->member);
        $page = $this->get('/')->filter('main')->text();
        self::assertStringNotContainsString('Skrito', $page);
        self::assertStringContainsString('ničesar pred sabo', $page);
    }

    /** Reported changes are shown to those who can do something about them. */
    public function testReportsWaitForWhoeverKeepsTheVenue(): void
    {
        $this->em()->persist(VenueFeedback::somethingChanged($this->venue)->setMessage('Rampa je zaprta.'));
        $this->em()->flush();
        $this->signIn($this->leader);
        self::assertStringContainsString('Rampa je zaprta.', $this->get('/')->filter('main')->text());

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        self::assertStringNotContainsString('Rampa je zaprta.', $this->get('/')->filter('main')->text());
    }

    /** A list names the space where a venue has several, so it asks every venue for its spaces. One question has to answer for all of them. */
    public function testTheSpacesOfEveryVenueComeWithTheList(): void
    {
        $this->performance($this->show, $this->venue, $this->day(1));
        $this->performance($this->show, $this->venue($this->leader, 'sever', true, 'Dom Primer'), $this->day(2));
        $member = $this->again($this->member);

        $coming = self::getContainer()->get(PerformanceRepository::class)->findComing($member, self::getContainer()->get(SiteTime::class)->today(), 6);
        self::assertCount(2, $coming);
        foreach ($coming as $performance) {
            $spaces = $performance->getVenue()->getSpaces();
            self::assertInstanceOf(PersistentCollection::class, $spaces);
            self::assertTrue($spaces->isInitialized(), $performance->getVenue()->getName());
        }
    }

    private function day(int $fromToday): string
    {
        return self::getContainer()->get(SiteTime::class)->today()->modify($fromToday.' days')->format('Y-m-d');
    }

    private function time(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('1970-01-01 '.$time);
    }
}
