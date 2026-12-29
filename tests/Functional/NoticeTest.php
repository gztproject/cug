<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Assignment;
use App\Entity\Contact;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Answer;
use App\Enum\CrewRole;
use App\Enum\NoticeChannel;
use App\Enum\NoticeKind;
use App\Tests\Support\FakePushService;
use Symfony\Component\Clock\Clock;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * What people are told about their work, and that each of them chooses which of it and how.
 * It is noon on 1 March 2031, and the site's clocks show the same.
 */
final class NoticeTest extends AppTestCase
{
    use NewsTestTrait;

    private const array WITH_MAIL = ['MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'CUG <cug@example.org>'];

    private User $lead;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        // Somebody who signs in now is still signed in then.
        $this->restartWith(['SESSION_LIFETIME' => '999999999', 'APP_TIMEZONE' => 'UTC']);
        self::mockTime('2031-03-01 12:00');
        $this->crew('sever')->setCalendarEnabled(true);
        $this->lead = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->member = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->show = $this->show($this->lead, 'sever', false, 'Nevihta');
        $this->venue = $this->venue($this->lead, 'sever', true);
    }

    // Choosing

    public function testEverybodyChooses(): void
    {
        $this->signIn($this->member);
        $page = $this->get('/account');
        self::assertSame(['Obvestilo'], $page->filter('#notices thead th')->each(static fn ($cell): string => $cell->text()), 'No mail on this site.');
        self::assertSame([
            'Ko delaš na izvedbi',
            'Nekdo te razporedi na izvedbo',
            'Izvedba, na kateri delaš, je odpovedana, potrjena ali spremenjena',
            'Nekdo te odstrani z izvedbe',
            'Večer pred izvedbo',
            'Tvoj odgovor po dveh dneh še manjka',
        ], $page->filter('#notices tbody th')->each(static fn ($cell): string => $cell->text()), 'Nothing about leading a crew.');
        self::assertCount(5, $page->filter('#notices input[type=checkbox][checked]'));
        self::assertSame('Večer pred izvedbo: Obvestilo', $page->filter('#notices input[name="notices[reminder][push]"]')->attr('aria-label'));

        $this->choose($page, without: ['notices[reminder][push]']);
        self::assertResponseRedirects('/account#notices', 303);
        $page = $this->client->followRedirect();
        self::assertSame('Shranjeno.', $page->filter('.flash')->text());
        self::assertCount(4, $page->filter('#notices input[type=checkbox][checked]'));
        self::assertSame(['{"reminder":{"push":false}}'], $this->notices('Vida'));

        // Only what differs from the usual is kept, so that the usual can change later.
        $this->choose($page, with: ['notices[reminder][push]']);
        self::assertSame(['[]'], $this->notices('Vida'));

        $this->client->request('POST', '/account/notices', ['notices' => ['asked' => ['push' => '1']]]);
        self::assertResponseRedirects('http://localhost/login', 302, 'Not without the token.');
        // What the page didn't offer isn't changed by leaving it out, and can't be sent along either.
        $this->client->request('POST', '/account/notices', ['_token' => $this->actionToken($this->venue), 'notices' => ['asked' => ['push' => '1'], 'accepted' => ['push' => '1', 'mail' => '1'], 'nonsense' => ['push' => '1']]]);
        self::assertSame(['{"changed":{"push":false},"nudge":{"push":false},"reminder":{"push":false},"removed":{"push":false}}'], $this->notices('Vida'));
    }

    public function testWhoeverLeadsACrewHasMoreToChoose(): void
    {
        $this->restartWith(self::WITH_MAIL);
        $this->signIn($this->again($this->lead));
        $page = $this->get('/account');
        self::assertSame(['Obvestilo', 'E-pošta'], $page->filter('#notices thead th')->each(static fn ($cell): string => $cell->text()));
        self::assertSame(['Ko vodiš ekipo', 'Nekdo sporoči, da ne more', 'Nekdo potrdi, da pride', 'Teden pred izvedbo kdo še ni odgovoril', 'Iz deljenega koledarja pride nekaj novega'], \array_slice($page->filter('#notices tbody th')->each(static fn ($cell): string => $cell->text()), 6));
        self::assertSame([
            'notices[asked][push]', 'notices[asked][mail]', 'notices[changed][push]', 'notices[changed][mail]', 'notices[removed][push]', 'notices[reminder][push]', 'notices[nudge][push]',
            'notices[declined][push]', 'notices[declined][mail]', 'notices[unanswered][push]', 'notices[incoming][push]',
        ], $page->filter('#notices input[type=checkbox][checked]')->each(static fn ($box): string => (string) $box->attr('name')), 'By mail only what must not be missed. A yes of somebody else changes nothing, so it is off.');

        $this->choose($page, with: ['notices[accepted][push]'], without: ['notices[asked][mail]']);
        self::assertSame(['{"accepted":{"push":true},"asked":{"mail":false}}'], $this->notices('Ana'));

        // Without mail on the site, that column isn't there, and saving leaves what was chosen for it.
        $this->restartWith(['MAILER_DSN' => 'null://null']);
        $this->signIn($this->again($this->lead));
        $form = $this->get('/account')->filter('form[name=notices]')->form();
        self::assertFalse($form->has('notices[asked][mail]'));
        $this->client->submit($form);
        self::assertSame(['{"accepted":{"push":true},"asked":{"mail":false}}'], $this->notices('Ana'));

        $this->signIn($this->user('jan', ['jug' => CrewRole::Administrator]));
        self::assertCount(0, $this->get('/account')->filter('#notices'), 'All of it comes from the calendar, which that crew doesn\'t use.');
    }

    // By mail

    public function testByMail(): void
    {
        $this->restartWith(self::WITH_MAIL);
        $performance = $this->assign('2031-03-14', $this->member, 'Lučni pult');
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown(), 'No device has notifications on.');
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail();
        self::assertEmailAddressContains($mail, 'To', 'vida@example.org');
        self::assertEmailSubjectContains($mail, 'Lahko prideš? Nevihta');
        self::assertEmailTextBodyContains($mail, "Lahko prideš? Nevihta\n\n14. 3. 2031, Gledališče Primer, Škofja Loka\nTvoja naloga: Lučni pult\n\nOdpri v CUG:\nhttp");
        self::assertEmailTextBodyContains($mail, '/performances/'.$performance->getId()."\n\nTo sporočilo si dobil, ker imaš za »Nekdo te razporedi na izvedbo« vklopljeno e-pošto. To spremeniš tukaj:\nhttp");
        self::assertEmailTextBodyContains($mail, '/account#notices');

        $this->forgetMail();
        $this->again($this->member)->chooseNotice(NoticeKind::Asked, NoticeChannel::Mail, false)->setLocale('en');
        $this->em()->flush();
        $second = $this->assign('2031-03-15', $this->member);
        $this->tasks('+3 minutes');
        self::assertEmailCount(0, message: 'Not for somebody who turned it off.');

        // The language is that of whoever gets it.
        $this->forgetMail();
        $this->again($this->member)->chooseNotice(NoticeKind::Removed, NoticeChannel::Mail, true);
        $this->em()->remove($this->em()->getRepository(Assignment::class)->findOneBy(['performance' => $second]) ?? self::fail());
        $this->em()->flush();
        $this->tasks('+3 minutes');
        self::assertEmailCount(1);
        $mail = self::getMailerMessage() ?? self::fail();
        self::assertEmailSubjectContains($mail, 'You are no longer on: Nevihta');
        self::assertEmailTextBodyContains($mail, 'You got this message because mail is on for "Somebody takes you off a performance".');
    }

    public function testNothingForWhoeverTurnedItOff(): void
    {
        $this->device($this->member, 'vidin');
        $this->again($this->member)->chooseNotice(NoticeKind::Asked, NoticeChannel::Push, false);
        $this->em()->flush();
        $this->assign('2031-03-14', $this->member);
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown());
        self::assertSame(0, $this->rows('assignment', 'announced_at IS NULL'), 'And it is not looked at again.');
    }

    // Changes

    public function testAChangeIsToldOnceItIsQuiet(): void
    {
        $this->device($this->member, 'vidin');
        $this->device($this->lead, 'anin');
        $declined = $this->user('jan', ['sever' => CrewRole::Viewer]);
        $this->device($declined, 'janov');
        $performance = $this->assign('2031-03-14', $this->member);
        $this->also($performance, $this->lead);
        $this->also($performance, $declined, Answer::Declined);
        $this->tasks('+3 minutes');
        FakePushService::shown();
        $where = '14. 3. 2031, Gledališče Primer, Škofja Loka';

        $this->edit($performance, ['callTime' => '14:00', 'startTime' => '19:30']);
        self::assertSame(['Vida changed'], $this->column("SELECT concat_ws(' ', u.name, n.kind) FROM pending_news n JOIN app_user u ON u.id = n.user_id"), 'Not whoever changed it, and not somebody who isn\'t coming.');
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown(), 'Somebody may still be at it.');
        $this->edit($performance, ['startTime' => '20:00']);
        $this->tasks('+3 minutes');
        self::assertSame([[
            'device' => 'vidin',
            'title' => 'Sprememba: Nevihta',
            'text' => $where."\nZbor 14:00, začetek 20:00\nNovo: ure",
            'path' => '/performances/'.$performance->getId(),
            'tag' => 'change-'.$performance->getId(),
        ]], FakePushService::shown(), 'Once, with how it is now.');
        self::assertSame(0, $this->rows('pending_news'));

        $this->edit($performance, ['status' => 'cancelled']);
        $this->tasks('+3 minutes');
        self::assertSame([['vidin', 'Odpovedano: Nevihta', $where]], $this->shownBriefly());

        // Cancelled by mistake and put right at once: nobody hears of either.
        $this->edit($performance, ['status' => 'confirmed']);
        $this->tasks('+3 minutes');
        self::assertSame([['vidin', 'Potrjeno: Nevihta', $where."\nZbor 14:00, začetek 20:00"]], $this->shownBriefly());
        $this->edit($performance, ['status' => 'cancelled']);
        $this->edit($performance, ['status' => 'confirmed']);
        self::assertSame(2, $this->rows('pending_news'));
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown());
        self::assertSame(0, $this->rows('pending_news'));

        $this->edit($performance, ['notes' => 'Parkirišče je za hišo.']);
        self::assertSame(0, $this->rows('pending_news'), 'Notes are read on the page.');

        // Archived is gone from every calendar.
        $this->client->request('POST', '/records/performance/'.$performance->getId().'/archive', ['_token' => $this->actionToken($this->venue)]);
        self::assertResponseRedirects();
        $this->tasks('+3 minutes');
        self::assertSame([['vidin', 'Ni več v koledarju: Nevihta', $where]], $this->shownBriefly());
    }

    /** A new day comes as a question, since what they said was about the other day. */
    public function testADayThatMoves(): void
    {
        $this->device($this->member, 'vidin');
        $performance = $this->assign('2031-03-14', $this->member);
        $this->tasks('+3 minutes');
        FakePushService::shown();
        $this->db()->executeStatement("UPDATE assignment SET answer = 'accepted', answered_at = now()");

        $this->edit($performance, ['startsOn' => '15. 3. 2031', 'startTime' => '19:30']);
        self::assertSame('Shranjeno. Dan se je spremenil, zato so vsi znova vprašani, ali lahko pridejo.', $this->client->followRedirect()->filter('.flash')->text());
        self::assertSame(['asked 2031-03-14'], $this->column("SELECT concat_ws(' ', answer, moved_from) FROM assignment"));
        self::assertSame(0, $this->rows('pending_news'), 'The question says the rest.');
        $this->tasks('+1 minute');
        self::assertSame([['vidin', 'Prestavljeno, lahko prideš? Nevihta', "15. 3. 2031, Gledališče Primer, Škofja Loka\nPrej: 14. 3. 2031\nZačetek 19:30"]], $this->shownBriefly());
        self::assertSame(0, $this->rows('assignment', 'moved_from IS NOT NULL OR announced_at IS NULL'));
    }

    public function testTakenOff(): void
    {
        $this->device($this->member, 'vidin');
        $performance = $this->assign('2031-03-14', $this->member);
        $person = '/performances/'.$performance->getId().'/people/'.$this->member->getId();
        $this->tasks('+3 minutes');
        FakePushService::shown();

        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->lead));
        $token = $this->actionToken($this->venue);
        $this->client->request('POST', $person, ['_token' => $token, 'works' => '0']);
        self::assertSame(0, $this->rows('assignment'));
        $this->tasks('+3 minutes');
        self::assertSame([[
            'device' => 'vidin',
            'title' => 'Nisi več na izvedbi: Nevihta',
            'text' => '14. 3. 2031, Gledališče Primer, Škofja Loka',
            'path' => '/performances/'.$performance->getId(),
            'tag' => 'removed-'.$performance->getId(),
        ]], FakePushService::shown());

        // Ticked again by mistake and unticked before they heard of it: they never do.
        $this->client->request('POST', $person, ['_token' => $token, 'works' => '1']);
        $this->client->request('POST', $person, ['_token' => $token, 'works' => '0']);
        self::assertSame(0, $this->rows('pending_news'));
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown());

        // Taken off by mistake and put back with what they had said: they hear of neither.
        $this->client->request('POST', $person, ['_token' => $token, 'works' => '1', 'answer' => 'accepted']);
        $this->tasks('+3 minutes');
        self::assertSame([['vidin', 'Delaš: Nevihta', '14. 3. 2031, Gledališče Primer, Škofja Loka']], $this->shownBriefly());
        $this->client->request('POST', $person, ['_token' => $token, 'works' => '0']);
        self::assertSame(1, $this->rows('pending_news', "kind = 'removed'"));
        $this->client->request('POST', $person, ['_token' => $token, 'works' => '1', 'answer' => 'accepted']);
        $this->tasks('+3 minutes');
        self::assertSame([], FakePushService::shown());
        self::assertSame(0, $this->rows('pending_news'));
        self::assertSame(1, $this->rows('assignment', "answer = 'accepted' AND announced_at IS NOT NULL"));
    }

    // Because of the time

    public function testTheEveningBefore(): void
    {
        $this->device($this->member, 'vidin');
        $this->device($this->lead, 'anin');
        $unanswered = $this->user('jan', ['sever' => CrewRole::Viewer]);
        $this->device($unanswered, 'janov');
        $declined = $this->user('eva', ['sever' => CrewRole::Viewer]);
        $this->device($declined, 'evin');
        $performance = $this->assign('2031-03-02', $this->member, 'Lučni pult');
        $performance->setCallTime(new \DateTimeImmutable('1970-01-01 14:00'))->setStartTime(new \DateTimeImmutable('1970-01-01 19:30'));
        $this->em()->flush();
        $this->also($performance, $unanswered, Answer::Asked);
        $this->also($performance, $declined, Answer::Declined);
        // Whoever doesn't want reminders gets none.
        $this->also($performance, $this->lead);
        $this->again($this->lead)->chooseNotice(NoticeKind::Reminder, NoticeChannel::Push, false);
        $this->em()->flush();
        $later = $this->assign('2031-03-03', $this->member);
        $this->db()->executeStatement("UPDATE assignment SET answer = 'accepted', answered_at = now(), answer_told_at = now() WHERE task IS NOT NULL");
        // They heard of it yesterday.
        $this->db()->executeStatement("UPDATE assignment SET announced_at = created_at - interval '1 day'");

        $this->tasks('+5 hours 59 minutes');
        self::assertSame([['anin', 'Ekipa Sever: 2 odgovora še manjkata', "Jan: 2. 3. 2031: Nevihta, Gledališče Primer, Škofja Loka\nVida: 3. 3. 2031: Nevihta, Gledališče Primer, Škofja Loka"]], $this->shownBriefly(), 'No reminder in the afternoon. Whoever leads hears who hasn\'t answered.');
        $this->tasks('+1 minute');
        $shown = FakePushService::shown();
        self::assertSame(['janov', 'vidin'], $this->sorted(array_column($shown, 'device')));
        $own = array_values(array_filter($shown, static fn (array $one): bool => 'vidin' === $one['device']))[0];
        self::assertSame([
            'device' => 'vidin',
            'title' => 'Jutri: Nevihta',
            'text' => "Gledališče Primer, Škofja Loka\nZbor 14:00, začetek 19:30\nTvoja naloga: Lučni pult",
            'path' => '/performances/'.$performance->getId(),
            'tag' => 'reminder-'.$performance->getId(),
        ], $own);
        self::assertStringEndsWith("\nTvoj odgovor še manjka. Lahko prideš?", array_values(array_filter($shown, static fn (array $one): bool => 'janov' === $one['device']))[0]['text']);
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown(), 'Once.');

        // Somebody who is put on it that evening has just been told.
        $late = $this->user('tin', ['sever' => CrewRole::Viewer]);
        $this->device($late, 'tinov');
        $this->also($performance, $late, Answer::Asked);
        $this->tasks('+3 minutes');
        self::assertSame([['tinov', 'Lahko prideš? Nevihta']], array_map(static fn (array $one): array => \array_slice($one, 0, 2), $this->shownBriefly()));
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown());

        // And nobody is woken: at ten it is too late for what wasn't said by then.
        $this->db()->executeStatement('UPDATE assignment SET reminded_at = NULL');
        $this->tasks('+4 hours');
        self::assertSame([], FakePushService::shown());
        self::assertSame('2031-03-01 22:05', $this->clockNow());
    }

    public function testAnAnswerThatIsMissing(): void
    {
        $this->device($this->member, 'vidin');
        $this->device($this->lead, 'anin');
        $performance = $this->assign('2031-03-20', $this->member);
        $outside = $this->contact($this->again($this->lead), 'sever', false, null, 'Jože Zunanji')->setWorksWithCrew(true);
        $this->em()->flush();
        $this->also($performance, $outside, Answer::Asked);
        $this->tasks('+3 minutes');
        self::assertSame(['Lahko prideš? Nevihta'], array_column(FakePushService::shown(), 'title'));

        // Two days later it is ten in the evening, so it waits until the morning.
        $this->tasks('+2 days 10 hours');
        self::assertSame([], FakePushService::shown());
        $this->tasks('+11 hours');
        self::assertSame([[
            'device' => 'vidin',
            'title' => 'Še čaka na tvoj odgovor: Nevihta',
            'text' => '20. 3. 2031, Gledališče Primer, Škofja Loka',
            'path' => '/performances/'.$performance->getId(),
            'tag' => 'nudge-'.$performance->getId(),
        ]], FakePushService::shown());
        $this->tasks('+1 day');
        self::assertSame([], FakePushService::shown(), 'Once.');

        // A week before, it is the lead's turn: also for somebody whom only they can ask.
        $this->tasks('+7 days');
        self::assertSame([], FakePushService::shown(), 'On the 12th it is still eight days.');
        $this->tasks('+1 day');
        $shown = FakePushService::shown();
        self::assertSame([[
            'device' => 'anin',
            'title' => 'Ekipa Sever: 2 odgovora še manjkata',
            'text' => 'Vida, Jože Zunanji: 20. 3. 2031: Nevihta, Gledališče Primer, Škofja Loka',
            'path' => '/#chase',
        ]], array_map(static fn (array $one): array => array_diff_key($one, ['tag' => 1]), $shown));
        $this->tasks('+1 day');
        self::assertSame([], FakePushService::shown(), 'Once.');

        // Asked again, it all begins again.
        $this->edit($performance, ['startsOn' => '21. 3. 2031']);
        self::assertSame(0, $this->rows('assignment', 'nudged_at IS NOT NULL OR chased_at IS NOT NULL'));
    }

    public function testAYesOnlyForWhoeverWantsToHearIt(): void
    {
        $this->device($this->lead, 'anin');
        $performance = $this->assign('2031-03-14', $this->member);
        $this->tasks('+3 minutes');
        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        $this->client->submit($this->get('/performances/'.$performance->getId())->filter('.answer form')->first()->form());
        $this->tasks('+1 minute');
        self::assertSame([], FakePushService::shown());

        $this->again($this->lead)->chooseNotice(NoticeKind::Accepted, NoticeChannel::Push, true);
        $this->em()->flush();
        $second = $this->assign('2031-03-15', $this->member);
        $this->tasks('+3 minutes');
        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->member));
        $this->client->submit($this->get('/performances/'.$second->getId())->filter('.answer form')->first()->form());
        $this->tasks('+1 minute');
        self::assertSame([['anin', 'Vida pride: Nevihta', '15. 3. 2031, Gledališče Primer, Škofja Loka']], $this->shownBriefly());
    }

    /**
     * @param list<string> $with    boxes to tick
     * @param list<string> $without boxes to untick
     */
    private function choose(Crawler $page, array $with = [], array $without = []): void
    {
        $form = $page->filter('form[name=notices]')->form();
        foreach ([...$with, ...$without] as $name) {
            $box = $form->get($name);
            self::assertInstanceOf(ChoiceFormField::class, $box);
            \in_array($name, $with, true) ? $box->tick() : $box->untick();
        }
        $this->client->submit($form);
    }

    /** @param array<string, string> $values */
    private function edit(Performance $performance, array $values): void
    {
        $this->client->getCookieJar()->clear();
        $this->signIn($this->again($this->lead));
        $this->get('/performances/'.$performance->getId().'/edit');
        $this->submit('performance', $values);
        self::assertResponseRedirects();
    }

    /** Somebody else on the same performance, who by default has said yes long ago. */
    private function also(Performance $performance, User|Contact $person, Answer $answer = Answer::Accepted): void
    {
        $performance = $this->again($performance);
        $this->assignment($performance, $this->em()->find($person::class, $person->getId()) ?? self::fail(), null, $answer);
    }

    /** @return list<array{string, string, string}> device, title and text */
    private function shownBriefly(): array
    {
        return array_map(static fn (array $one): array => [$one['device'], $one['title'], $one['text']], FakePushService::shown());
    }

    private function clockNow(): string
    {
        return Clock::get()->now()->format('Y-m-d H:i');
    }

    /** @return list<string> */
    private function notices(string $name): array
    {
        return $this->column("SELECT notices::text FROM app_user WHERE name = '".$name."'");
    }

    private function forgetMail(): void
    {
        static::getContainer()->get('mailer.message_logger_listener')->reset();
    }
}
