<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Calendar\SiteTime;
use App\Entity\Contact;
use App\Entity\Crew;
use App\Entity\Invitation;
use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Answer;
use App\Enum\CrewRole;
use App\Service\InvitationManager;

/**
 * Whoever leads a crew puts people on a performance, and each of them says whether they can come.
 * A lead can answer for anybody, and that is the only way for people who work with the crew without an account.
 */
final class AnswerTest extends AppTestCase
{
    private User $leader;
    private User $member;
    private Venue $venue;
    private Show $show;
    private Performance $performance;
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->leader = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->member = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $this->crew('sever')->setCalendarEnabled(true);
        $this->venue = $this->venue($this->leader, 'sever', true);
        $this->show = $this->show($this->leader, 'sever', false, 'Nevihta');
        $this->performance = $this->performance($this->show, $this->venue, $this->day(5));
        $this->path = '/performances/'.$this->performance->getId();
    }

    public function testSomebodyIsAskedAndSaysYes(): void
    {
        $this->signIn($this->leader);
        $this->get($this->path.'/people');
        $this->submit('form', [$this->id($this->member) => ['works' => '1', 'task' => 'Lučni pult']]);
        self::assertSame(['asked'], $this->column('SELECT answer FROM assignment'));
        self::assertSame('Vida (čaka)', $this->get('/calendar?month='.substr($this->day(5), 0, 7))->filter('[data-names]')->text());

        $this->signIn($this->member);
        $page = $this->get('/');
        self::assertSame('Na tej izvedbi delaš: Lučni pult. Lahko prideš?', $page->filter('.next .answer.is-asked strong')->text(), 'The page begins with it.');
        self::assertCount(0, $page->filter('#answers'), 'Not a second time further down.');
        self::assertSame('Čaka na tvoj odgovor', $this->get('/calendar?month='.substr($this->day(5), 0, 7))->filter('.calendar-entry.is-mine .calendar-status')->text());
        $page = $this->get($this->path);
        self::assertSame(['Pridem', 'Ne morem', 'Sporoči, da ne morem'], $page->filter('.answer button, .answer summary')->each(static fn ($button): string => $button->text()));
        self::assertCount(0, $page->filter('#people form'), 'Only a lead enters answers for others.');

        $this->client->submit($page->filter('.answer form')->first()->form());
        self::assertResponseRedirects($this->path, 303);
        $page = $this->client->followRedirect();
        self::assertSame('Hvala. Zapisano je, da prideš.', $page->filter('.flash')->text());
        self::assertSame('Zapisano je, da prideš. Tvoja naloga: Lučni pult', $page->filter('.answer p')->text());
        self::assertSame(['Vseeno ne morem', 'Sporoči, da ne morem'], $page->filter('.answer button, .answer summary')->each(static fn ($button): string => $button->text()));
        self::assertSame(['accepted '.$this->member->getId()], $this->column("SELECT concat_ws(' ', answer, answered_by_id) FROM assignment"));
        self::assertSame('Vida', $page->filter('#people .row-title')->text(), 'A yes is the ordinary case and isn\'t said.');
    }

    public function testANoWithItsReason(): void
    {
        $other = $this->performance($this->show, $this->venue, $this->day(9));
        $this->assignment($this->performance, $this->member, 'Lučni pult', Answer::Asked);
        $this->assignment($other, $this->member, null, Answer::Asked);
        $this->signIn($this->member);

        $page = $this->get('/');
        self::assertCount(1, $page->filter('#answers li'), 'The later one waits in the list.');
        $this->client->submit($page->filter('.next .answer-no form')->form(['reason' => '  Zdravnik ob 17h  ']));
        self::assertResponseRedirects('/', 303, 'Back to where the question was.');
        self::assertSame('Zapisano je, da ne moreš. Kdor vodi ekipo, bo obveščen.', $this->client->followRedirect()->filter('.flash')->text());
        self::assertSame(['declined Zdravnik ob 17h', 'asked'], $this->column("SELECT concat_ws(' ', answer, reason) FROM assignment ORDER BY id"));

        $page = $this->get('/');
        self::assertSame('/performances/'.$other->getId(), $page->filter('.next h2 a')->attr('href'), 'Where somebody isn\'t going isn\'t their next call.');
        self::assertCount(1, $this->get('/calendar?mine=1&month='.substr($this->day(9), 0, 7))->filter('.calendar-entry'));
        $page = $this->get($this->path);
        self::assertSame('Zapisano je, da ne moreš. Razlog: Zdravnik ob 17h', $page->filter('.answer p')->text());
        $this->client->submit($page->filter('.answer form')->form());
        self::assertSame('accepted', $this->column('SELECT answer FROM assignment ORDER BY id')[0], 'Somebody may change their mind.');
        self::assertSame([''], $this->column("SELECT coalesce(reason, '') FROM assignment ORDER BY id LIMIT 1"), 'The reason goes with the no.');

        $this->signIn($this->again($this->leader));
        $this->db()->executeStatement("UPDATE assignment SET answer = 'declined', reason = 'Zdravnik' WHERE task IS NOT NULL");
        $rows = $this->get('/')->filter('#chase li');
        self::assertSame(['Vida Ne more', 'Vida Čaka na odgovor'], $rows->each(static fn ($row): string => $row->filter('.row-title')->text()));
        self::assertSame('Razlog: Zdravnik', $rows->first()->filter('.row-note')->text());
        self::assertSame($this->path.'#people', $rows->first()->filter('a')->attr('href'));
    }

    /** After a phone call, or for somebody who never opens the page. */
    public function testALeadAnswersForSomebody(): void
    {
        $this->assignment($this->performance, $this->member, null, Answer::Asked);
        $this->signIn($this->leader);

        $page = $this->get($this->path);
        self::assertSame(['Vpiši, da pride: Vida', 'Vpiši, da ne more: Vida', 'Vprašaj znova: Vida'], $page->filter('#people form button')->each(static fn ($button): string => $button->text()));
        $this->client->submit($page->filter('#people form')->eq(1)->form());
        self::assertResponseRedirects($this->path.'#people', 303);
        $page = $this->client->followRedirect();
        self::assertSame('Vida Ne more', $page->filter('#people .row-title')->text());
        self::assertSame(['Vpiši, da pride: Vida'], $page->filter('#people form button')->each(static fn ($button): string => $button->text()));
        self::assertSame(['declined '.$this->leader->getId().' told'], $this->column("SELECT concat_ws(' ', answer, answered_by_id, CASE WHEN answer_told_at IS NULL THEN 'untold' ELSE 'told' END) FROM assignment"), 'A lead isn\'t told what a lead entered.');

        $this->get($this->path.'/people');
        $this->submit('form', [$this->id($this->member) => ['works' => '1', 'answer' => 'accepted']]);
        self::assertSame(['accepted'], $this->column('SELECT answer FROM assignment'));
        self::assertCount(0, $this->client->followRedirect()->filter('#people form'));

        // Asking again is the reminder: the person is told once more.
        $this->db()->executeStatement("UPDATE assignment SET answer = 'asked', announced_at = now()");
        $this->client->submit($this->get($this->path)->filter('#people form')->eq(2)->form());
        self::assertSame(['asked not told yet'], $this->column("SELECT concat_ws(' ', answer, CASE WHEN announced_at IS NULL THEN 'not told yet' END) FROM assignment"));
    }

    public function testOnlyOnesOwnAnswer(): void
    {
        $assignment = $this->assignment($this->performance, $this->member, null, Answer::Asked);
        $to = '/assignments/'.$assignment->getId().'/answer';
        $other = $this->user('jan', ['sever' => CrewRole::Editor]);

        $this->signIn($this->member);
        $token = (string) $this->get($this->path)->filter('.answer input[name=_token]')->attr('value');
        $this->client->request('POST', $to, ['answer' => 'accepted']);
        self::assertResponseRedirects('http://localhost/login', 302, 'Not without the token.');
        $this->client->request('POST', $to, ['_token' => $token, 'answer' => 'asked']);
        self::assertResponseStatusCodeSame(400, 'Yes or no.');

        foreach ([$other, $this->leader] as $somebodyElse) {
            $this->signIn($somebodyElse);
            $this->get($this->path);
            self::assertCount(0, $this->client->getCrawler()->filter('.answer'));
            $this->client->request('POST', $to, ['_token' => $this->token(), 'answer' => 'accepted']);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertSame(['asked'], $this->column('SELECT answer FROM assignment'));

        // The crew that asked has given the show away.
        $this->again($this->show)->setScope(new Scope($this->crew('jug'), true));
        $this->em()->flush();
        $this->signIn($this->again($this->member));
        $this->client->request('POST', $to, ['_token' => $this->token(), 'answer' => 'accepted']);
        self::assertResponseStatusCodeSame(404);
    }

    /** What people said was about another day. */
    public function testANewDayAsksAgain(): void
    {
        $this->assignment($this->performance, $this->member);
        $this->assignment($this->performance, $this->leader);
        $this->signIn($this->leader);

        $this->get($this->path.'/edit');
        $this->submit('performance', ['notes' => 'Parkirišče je za hišo.']);
        self::assertSame('Shranjeno.', $this->client->followRedirect()->filter('.flash')->text());
        self::assertSame(['accepted', 'accepted'], $this->column('SELECT answer FROM assignment'));

        $this->get($this->path.'/edit');
        $this->submit('performance', ['startsOn' => new \DateTimeImmutable($this->day(6))->format('j. n. Y')]);
        self::assertSame('Shranjeno. Dan se je spremenil, zato so vsi znova vprašani, ali lahko pridejo.', $this->client->followRedirect()->filter('.flash')->text());
        self::assertSame(['Ana accepted', 'Vida asked'], $this->column("SELECT concat_ws(' ', u.name, a.answer) FROM assignment a JOIN app_user u ON u.id = a.user_id ORDER BY 1"), 'Whoever moved it is there.');
    }

    /** Somebody works with the crew and has no account. The lead puts them on a date and enters what they said. */
    public function testSomebodyWithoutAnAccount(): void
    {
        $this->signIn($this->leader);
        $page = $this->get('/crews/'.$this->crew('sever')->getId());
        $this->client->click($page->filter('#outside')->selectLink('Dodaj osebo brez računa')->link());
        self::assertSame('1', $this->client->getCrawler()->filter('#contact_worksWithCrew')->attr('checked') ? '1' : '0');
        $this->submit('contact', ['name' => 'Jože Zunanji', 'phone' => '+386 40 123 456']);
        self::assertResponseRedirects('/crews/'.$this->crew('sever')->getId().'#outside', 303);
        self::assertSame('Jože Zunanji', $this->client->followRedirect()->filter('#outside .row-title')->text());
        $outside = $this->em()->getRepository(Contact::class)->findOneBy(['name' => 'Jože Zunanji']);
        self::assertInstanceOf(Contact::class, $outside);

        $page = $this->get($this->path.'/people');
        self::assertSame(['Ana', 'Jože Zunanji', 'Vida'], $page->filter('.field-checkbox label')->each(static fn ($label): string => $label->text()));
        self::assertSame('brez računa', $page->filter('.person-row')->eq(1)->filter('.tag')->text());
        $this->submit('form', [$this->id($outside) => ['works' => '1', 'task' => 'Sledilec']]);
        $page = $this->client->followRedirect();
        self::assertSame('Jože Zunanji Čaka na odgovor', $page->filter('#people .row-title')->text());
        self::assertSame('Sledilec, brez računa', $page->filter('#people .row-detail')->text());
        self::assertSame('tel:+38640123456', $page->filter('#people a[href^="tel:"]')->attr('href'), 'Whom to call is right there.');
        self::assertSame(['Vpiši, da pride: Jože Zunanji', 'Vpiši, da ne more: Jože Zunanji'], $page->filter('#people form button')->each(static fn ($button): string => $button->text()), 'Nobody to ask again: they are told nothing.');
        $this->client->submit($page->filter('#people form')->first()->form());
        self::assertSame(['accepted'], $this->column('SELECT answer FROM assignment WHERE user_id IS NULL'));

        $month = $this->get('/calendar?month='.substr($this->day(5), 0, 7));
        self::assertSame('Jože Zunanji', $month->filter('[data-names]')->text());
        // As the page writes it, with its letters escaped.
        self::assertStringContainsString('"'.$this->id($outside).'":{"name":"Jo\u017ee Zunanji","outside":true}', (string) $month->filter('[data-controller="crew-menu"]')->attr('data-crew-menu-crews-value'));

        // Somebody from the crew's contacts who doesn't work with it isn't offered.
        $this->contact($this->again($this->leader), 'sever', false, null, 'Hišni Tehnik');
        self::assertCount(3, $this->get($this->path.'/people')->filter('.person-row'));
        $stranger = $this->contact($this->again($this->leader), 'jug', true, null, 'Tuja Oseba')->setWorksWithCrew(true);
        $this->em()->flush();
        $this->client->request('POST', $this->path.'/people/'.$this->id($stranger), ['_token' => $this->token(), 'works' => '1']);
        self::assertResponseStatusCodeSame(404, 'Only of this crew.');
    }

    /** Once they have an account, what they were put on is theirs, with what was answered for them. */
    public function testAnAccountTakesOverWhatWasEnteredBefore(): void
    {
        $outside = $this->contact($this->leader, 'sever', false, null, 'Jože Zunanji')->setWorksWithCrew(true)->setEmail('joze@example.org');
        $this->assignment($this->performance, $outside, 'Sledilec');
        $later = $this->performance($this->show, $this->venue, $this->day(8));
        $this->assignment($later, $outside, null, Answer::Asked);

        // Invited from the contact: the invitation knows who it is for.
        $invitation = new Invitation($this->crew('sever'))->setName('Jože Zunanji')->setEmail('joze@example.org')->setContact($outside);
        $invitation->renew(new \DateTimeImmutable());
        $this->em()->persist($invitation);
        $joze = $this->user('joze', []);
        static::getContainer()->get(InvitationManager::class)->accept($invitation, $joze);

        self::assertSame(['accepted Sledilec', 'asked'], $this->column("SELECT concat_ws(' ', answer, task) FROM assignment WHERE user_id = '".$joze->getId()."' ORDER BY id"));
        self::assertSame(0, $this->rows('assignment', 'contact_id IS NOT NULL'));
        $this->signIn($this->again($joze));
        $page = $this->get('/');
        self::assertSame($this->path, $page->filter('.next.is-mine h2 a')->attr('href'));
        self::assertCount(1, $page->filter('#answers li'), 'And now they can answer for themselves.');
        self::assertCount(0, $this->get('/crews/'.$this->crew('sever')->getId())->filter('#outside li'), 'A member like the others.');
    }

    /** Somebody who got their account another way says so themselves. */
    public function testThatIsMe(): void
    {
        $outside = $this->contact($this->leader, 'sever', false, null, 'VIDA')->setWorksWithCrew(true);
        $this->contact($this->leader, 'sever', false, null, 'Jože Zunanji')->setWorksWithCrew(true);
        $elsewhere = $this->contact($this->leader, 'jug', true, null, 'Vida')->setWorksWithCrew(true);
        $this->em()->flush();
        $this->assignment($this->performance, $outside, 'Sledilec');

        $this->signIn($this->user('jan', ['sever' => CrewRole::Viewer]));
        self::assertCount(0, $this->get('/')->filter('form[action$="/claim"]'), 'Not for somebody with another name.');
        $this->client->request('POST', '/contacts/'.$outside->getId().'/claim', ['_token' => $this->token()]);
        self::assertResponseStatusCodeSame(404);

        $this->signIn($this->again($this->member));
        $page = $this->get('/');
        self::assertSame(['/contacts/'.$outside->getId().'/claim'], $page->filter('form[action$="/claim"]')->each(static fn ($form): string => (string) $form->attr('action')), 'Only in their own crew.');
        self::assertStringContainsString('Ekipa Sever ima vpisano osebo brez računa: VIDA. Si to ti?', $page->filter('.offer')->text());
        $this->client->request('POST', '/contacts/'.$elsewhere->getId().'/claim', ['_token' => $this->token()]);
        self::assertResponseStatusCodeSame(404);

        $this->client->submit($this->get('/')->filter('form[action$="/claim"]')->form());
        $page = $this->client->followRedirect();
        self::assertSame('Povezano. Kar je bilo vpisano zate, je zdaj tvoje.', $page->filter('.flash')->first()->text());
        self::assertSame($this->path, $page->filter('.next.is-mine h2 a')->attr('href'));
        self::assertCount(0, $page->filter('form[action$="/claim"]'));
        self::assertSame($this->id($this->member), $this->again($outside)->getAccount()?->getId()->toRfc4122());
    }

    public function testWhoMaySayThatSomebodyWorksWithTheCrew(): void
    {
        $this->signIn($this->member);
        self::assertCount(0, $this->get('/contacts/new')->filter('#contact_worksWithCrew'), 'Only whoever leads a crew with a calendar.');
        self::assertCount(0, $this->get('/crews/'.$this->crew('sever')->getId())->filter('#outside a[href*="works="]'));

        $editorElsewhere = $this->user('jan', ['sever' => CrewRole::Administrator, 'jug' => CrewRole::Editor]);
        $this->signIn($editorElsewhere);
        $this->get('/contacts/new');
        $this->submit('contact', ['name' => 'Jože Zunanji', 'worksWithCrew' => '1', 'scope' => ['keeper' => $this->id($this->crew('jug'))]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('To lahko označi samo, kdor vodi to ekipo, in ekipa mora uporabljati koledar.', $this->client->getCrawler()->filter('.form-error')->text());
        $this->submit('contact', ['name' => 'Jože Zunanji', 'worksWithCrew' => '1', 'scope' => ['keeper' => 'me']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Izberi ekipo, s katero dela. »Samo jaz« tu ne gre.', $this->client->getCrawler()->filter('.form-error')->text());
        self::assertSame(0, $this->rows('contact'));
    }

    private function day(int $fromToday): string
    {
        return self::getContainer()->get(SiteTime::class)->today()->modify($fromToday.' days')->format('Y-m-d');
    }

    private function id(User|Contact|Crew $record): string
    {
        return $record->getId()->toRfc4122();
    }

    /** The token that every button of the pages carries, so it can't be what stops a request. */
    private function token(): string
    {
        return $this->actionToken($this->venue);
    }
}
