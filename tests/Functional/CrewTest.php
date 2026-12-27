<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\CrewMembership;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Enum\MembershipSource;
use App\Service\MailSender;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mime\Email;

/** Crews, who leads them, invitations, and what an administrator of the site sees when. */
final class CrewTest extends AppTestCase
{
    use AppClientTrait;

    private User $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->head = $this->user('vid', ['sever' => CrewRole::Administrator]);
    }

    public function testMembersSeeEachOtherAndOnlyTheHeadManages(): void
    {
        $viewer = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $sever = '/crews/'.$this->crew('sever')->getId();
        $jug = '/crews/'.$this->crew('jug')->getId();

        $this->signIn($viewer);
        $page = $this->get($sever);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#members', 'Vid');
        self::assertSelectorTextNotContains('#members', 'vid@example.org');
        self::assertCount(0, $page->filter('a[href*="/invite"], a[href*="/memberships/"], a[href$="/edit"]'));
        $this->get($sever.'/invite');
        self::assertResponseStatusCodeSame(403);
        $this->get($jug);
        self::assertResponseStatusCodeSame(404);

        $this->signIn($this->head);
        $page = $this->get($sever);
        self::assertSelectorTextContains('#members', 'vida@example.org');
        self::assertCount(1, $page->filter('a[href*="/invite"]'));
        $this->get($jug);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheHeadChangesRolesAndRemovesPeople(): void
    {
        $viewer = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $membership = $viewer->getMembershipIn($this->crew('sever'));
        self::assertNotNull($membership);
        $edit = '/memberships/'.$membership->getId().'/edit';
        $this->signIn($this->head);

        $this->get($edit);
        $this->submit('membership', ['role' => CrewRole::Editor->value]);
        self::assertResponseRedirects('/crews/'.$this->crew('sever')->getId());
        self::assertTrue($this->again($viewer)->isEditorOf($this->crew('sever')));

        $this->client->submit($this->get($edit)->filter('form[action$="/remove"]')->form());
        self::assertFalse($this->again($viewer)->hasCrew());

        // At once, on every page.
        $this->signIn($this->again($viewer));
        $this->get('/');
        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h1', 'Nisi v nobeni ekipi');
    }

    public function testSomebodyHasToLeadTheCrew(): void
    {
        $membership = $this->head->getMembershipIn($this->crew('sever'));
        self::assertNotNull($membership);
        $edit = '/memberships/'.$membership->getId().'/edit';
        $this->signIn($this->head);

        $page = $this->get($edit);
        self::assertCount(0, $page->filter('form[action$="/remove"]'));
        $this->submit('membership', ['role' => CrewRole::Viewer->value]);
        self::assertResponseStatusCodeSame(422);
        $venue = $this->venue($this->again($this->head), 'sever', true);
        $this->client->request('POST', '/memberships/'.$membership->getId().'/remove', ['_token' => $this->actionToken($venue)]);
        self::assertTrue($this->again($this->head)->isAdministratorOf($this->crew('sever')));

        $this->user('nina', ['sever' => CrewRole::Administrator]);
        $this->get($edit);
        $this->submit('membership', ['role' => CrewRole::Viewer->value]);
        self::assertResponseRedirects();
    }

    public function testMembershipsFromTheProviderAreNotChangedHere(): void
    {
        $user = $this->user('ziva', []);
        $membership = CrewMembership::of($user, $this->crew('sever'), CrewRole::Editor, MembershipSource::Oidc);
        $this->em()->persist($membership);
        $this->em()->flush();
        $this->signIn($this->head);

        $page = $this->get('/crews/'.$this->crew('sever')->getId());
        self::assertSelectorTextContains('#members', 'iz skupin ponudnika prijave');
        self::assertCount(0, $page->filter('a[href*="'.$membership->getId().'"]'));
        $this->get('/memberships/'.$membership->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
    }

    // Everybody has a crew

    public function testNobodyWithoutACrewGetsIn(): void
    {
        $user = $this->user('nina', []);
        $venue = $this->venue($user, null, false, 'Moji zapiski');
        $this->signIn($user);

        foreach (['/', $this->authorizePath(), '/venues/'.$venue->getId(), '/shows', '/contacts', '/search?q=a', '/crews', '/ideas/new'] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(403, $path);
            self::assertSelectorTextContains('h1', 'Nisi v nobeni ekipi');
        }
        $this->get('/account');
        self::assertResponseIsSuccessful();

        // Theirs again once they are in one.
        $this->em()->persist(CrewMembership::of($this->again($user), $this->crew('sever'), CrewRole::Viewer));
        $this->em()->flush();
        $this->get('/venues/'.$venue->getId());
        self::assertResponseIsSuccessful();
    }

    public function testAnAppStopsWorkingForSomebodyWithoutACrew(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        $tokens = $this->connect($user);
        self::assertSame(200, $this->api($tokens, '/venues'));

        $user = $this->again($user);
        $user->getMemberships()->clear();
        $this->em()->flush();
        self::assertSame(403, $this->api($tokens, '/venues'));
        self::assertStringContainsString('urn:cug:problem:no-crew', (string) $this->client->getResponse()->getContent());
    }

    // The administrator view

    public function testAnAdministratorIsLikeAnybodyElseUntilTheySwitch(): void
    {
        $admin = $this->user('alma', ['sever' => CrewRole::Editor], admin: true);
        $shared = $this->venue($this->head, 'jug', true);
        $private = $this->venue($this->head, 'jug', false, 'Skrivno prizorišče');
        $jug = '/crews/'.$this->crew('jug')->getId();
        $this->signIn($admin);

        foreach ([$jug => 404, '/admin' => 403, '/admin/user' => 403, '/admin/venue-claims' => 403, '/records/venue/'.$shared->getId().'/delete' => 403] as $path => $status) {
            $this->get($path);
            self::assertResponseStatusCodeSame($status, $path);
        }
        self::assertSelectorTextNotContains('.rows', 'Ekipa Jug', (string) $this->get('/crews')->html());
        self::assertCount(0, $this->client->getCrawler()->filter('.admin-bar'));

        $this->signInToAdminView($this->again($admin));
        self::assertSelectorTextContains('.rows', 'Ekipa Sever', (string) $this->get('/crews')->html());
        self::assertAnySelectorTextContains('.rows .row-title', 'Ekipa Jug');
        self::assertCount(1, $this->client->getCrawler()->filter('.admin-bar'));
        foreach ([$jug, '/admin/user', '/admin/venue-claims', '/records/venue/'.$shared->getId().'/delete'] as $path) {
            $this->get($path);
            self::assertResponseIsSuccessful($path);
        }
        $this->get('/venues/'.$private->getId());
        self::assertResponseStatusCodeSame(404, 'What another crew keeps to itself stays hidden.');

        $this->client->submit($this->get('/')->filter('.admin-bar form')->form());
        $this->get($jug);
        self::assertResponseStatusCodeSame(404);
    }

    public function testOnlyAdministratorsSwitch(): void
    {
        $this->signIn($this->head);
        self::assertCount(0, $this->get('/account')->filter('form[action*="administrator-view"]'));
        $token = $this->actionToken($this->venue($this->again($this->head), 'sever', true));
        $this->client->request('POST', '/account/administrator-view/on', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    /** Somebody has to be able to make the first crew. */
    public function testAnAdministratorWithoutACrewGetsInThroughTheirView(): void
    {
        $this->signIn($this->user('alma', [], admin: true));
        $page = $this->get('/');
        self::assertResponseStatusCodeSame(403);
        $this->client->submit($page->filter('form[action$="/administrator-view/on"]')->form());
        self::assertResponseRedirects('/crews');
        $this->get('/admin/crew/new');
        self::assertResponseIsSuccessful();
    }

    // Invitations

    public function testAnInvitationMakesAnAccountAndPutsItInTheCrew(): void
    {
        $link = $this->invite('Nova@Example.org', CrewRole::Editor);
        self::assertSelectorTextContains('#invitations', 'nova@example.org');
        self::assertSelectorTextContains('#invitations', 'Pošta ni bila poslana');
        self::assertNull($this->client->getRequest()->getSession()->get('invitation_link'), 'Shown once.');
        self::assertSame(0, $this->rows('invitation', 'position(:token in t::text) > 0', ['token' => basename($link)]), 'Only its hash is stored.');

        $this->client->getCookieJar()->clear();
        $page = $this->get($link);
        self::assertResponseIsSuccessful();
        self::assertSame(['Nova Oseba', 'nova@example.org'], [$page->filter('#registration_name')->attr('value'), $page->filter('#registration_email')->attr('value')]);
        $this->submit('registration', ['name' => 'Nova Oseba', 'password' => 'kratko']);
        self::assertResponseStatusCodeSame(422);
        $this->submit('registration', ['name' => 'Nova Oseba', 'password' => self::PASSWORD]);
        self::assertResponseRedirects('/crews/'.$this->crew('sever')->getId());
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#members', 'Nova Oseba');

        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'nova@example.org']);
        self::assertSame(CrewRole::Editor, $user?->getMembershipIn($this->crew('sever'))?->getRole());
        self::assertFalse($user->isAdmin());
        self::assertSame(0, $this->rows('invitation'));

        $this->client->getCookieJar()->clear();
        $this->get($link);
        self::assertResponseStatusCodeSame(404, 'It works once.');
    }

    public function testSomebodyWithAnAccountSignsInAndJoins(): void
    {
        $user = $this->user('nina', []);
        $link = $this->invite('nina@example.org', CrewRole::Viewer);

        $this->client->getCookieJar()->clear();
        $this->get($link);
        $this->submit('registration', ['name' => 'Nina', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'račun že obstaja');

        $this->client->clickLink('Račun že imam');
        $this->client->submit($this->client->getCrawler()->filter('form[action="/login"]')->form(['_username' => 'nina@example.org', '_password' => self::PASSWORD]));
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Povabilo v ekipo Ekipa Sever');
        self::assertFalse($this->again($user)->hasCrew(), 'Signing in alone doesn\'t accept anything.');
        $this->client->submit($page->filter('form[action$="/join"]')->form());
        self::assertResponseRedirects('/crews/'.$this->crew('sever')->getId());
        self::assertSame(CrewRole::Viewer, $this->again($user)->getMembershipIn($this->crew('sever'))?->getRole());
    }

    #[TestWith([CrewRole::Administrator, CrewRole::Viewer, CrewRole::Administrator])]
    #[TestWith([CrewRole::Viewer, CrewRole::Editor, CrewRole::Editor])]
    public function testAnInvitationNeverTakesARoleAway(CrewRole $has, CrewRole $invited, CrewRole $keeps): void
    {
        $user = $this->user('nina', ['sever' => $has]);
        // To another address of theirs, which the crew can't know.
        $link = $this->invite('druga@example.org', $invited);
        $this->signIn($this->again($user));
        $this->client->submit($this->get($link)->filter('form[action$="/join"]')->form());

        self::assertSame($keeps, $this->again($user)->getMembershipIn($this->crew('sever'))?->getRole());
        self::assertSame(1, $this->again($user)->getMemberships()->count());
    }

    public function testInvitingAgainReplacesTheLinkAndWithdrawingEndsIt(): void
    {
        $first = $this->invite('nova@example.org', CrewRole::Viewer);
        $second = $this->invite('nova@example.org', CrewRole::Editor);
        self::assertSame(1, $this->rows('invitation'));
        $this->get($first);
        self::assertResponseStatusCodeSame(404);
        $this->get($second);
        self::assertResponseIsSuccessful();

        $page = $this->get('/crews/'.$this->crew('sever')->getId());
        $this->client->submit($page->filter('form[action$="/renew"]')->form());
        $this->client->followRedirect();
        $third = $this->newLink();
        $this->get($second);
        self::assertResponseStatusCodeSame(404);

        $page = $this->get('/crews/'.$this->crew('sever')->getId());
        $this->client->submit($page->filter('form[action$="/withdraw"]')->form());
        $this->get($third);
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnOldInvitationIsWorthNothing(): void
    {
        $link = $this->invite('nova@example.org', CrewRole::Viewer);
        $this->db()->executeStatement("UPDATE invitation SET expires_at = '2020-01-01'");
        $this->client->getCookieJar()->clear();
        $this->get($link);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->rows('app_user', "email = 'nova@example.org'"));
    }

    public function testMembersAreNotInvitedAgain(): void
    {
        $this->user('nina', ['sever' => CrewRole::Viewer]);
        $this->signIn($this->head);
        $this->get('/crews/'.$this->crew('sever')->getId().'/invite');
        $this->submit('invitation', ['name' => 'Nina', 'email' => 'NINA@example.org']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testNobodyMakesAnAccountWhenPasswordsAreOff(): void
    {
        $link = $this->invite('nova@example.org', CrewRole::Viewer);
        $this->restartWith(['LOCAL_LOGIN_ENABLED' => 'false']);
        self::assertCount(0, $this->get($link)->filter('form[name="registration"]'));
        $this->client->request('POST', $link, ['registration' => ['name' => 'X', 'email' => 'nova@example.org', 'password' => self::PASSWORD]]);
        self::assertSame(0, $this->rows('app_user', "email = 'nova@example.org'"));
    }

    public function testTheLinkIsMailedWhenTheServerCanSendMail(): void
    {
        $this->restartWith(['MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'CUG <cug@example.org>']);
        $this->signIn($this->again($this->head));
        $this->get('/crews/'.$this->crew('sever')->getId().'/invite');
        $this->submit('invitation', ['name' => 'Nova Oseba', 'email' => 'nova@example.org', 'role' => 'viewer', 'note' => 'Se vidimo na vaji & <po njej>.']);

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame(['"Nova Oseba" <nova@example.org>', '"CUG" <cug@example.org>', '"Vid" <vid@example.org>', 'Vid te vabi v ekipo Ekipa Sever'], [$mail->getTo()[0]->toString(), $mail->getFrom()[0]->toString(), $mail->getReplyTo()[0]->toString(), $mail->getSubject()]);
        self::assertStringStartsWith('Pozdrav, Nova Oseba!', (string) $mail->getTextBody());
        self::assertStringContainsString("Vid sporoča:\n\nSe vidimo na vaji & <po njej>.\n", (string) $mail->getTextBody());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#invitations', 'Povabilo je poslano');
        self::assertStringContainsString($this->newLink(), (string) $mail->getTextBody());
    }

    /** Nobody uses the site to send strangers somewhere else. */
    #[TestWith(['note', 'Poglej https://evil.example.org'])]
    #[TestWith(['name', 'www.evil.example.org'])]
    public function testALetterHoldsNoOtherAddresses(string $field, string $text): void
    {
        $this->signIn($this->head);
        $this->get('/crews/'.$this->crew('sever')->getId().'/invite');
        $this->submit('invitation', ['name' => 'Nova Oseba', 'email' => 'nova@example.org', $field => $text]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form[name="invitation"]', 'Brez spletnih naslovov');
    }

    public function testPeopleWhoNeverCameAreForgotten(): void
    {
        $contact = $this->contact($this->head, 'sever', false)->setEmail('oseba@example.org');
        $this->em()->flush();
        foreach (['stara' => '-31 days', 'nedavna' => '-29 days'] as $who => $expired) {
            $this->invite($who.'@example.org', CrewRole::Viewer);
            $this->db()->executeStatement('UPDATE invitation SET expires_at = CAST(now() AS timestamp) + CAST(:time AS interval) WHERE email = :email', ['time' => $expired, 'email' => $who.'@example.org']);
        }
        $this->invite('nova@example.org', CrewRole::Viewer);
        self::assertSame(['nedavna@example.org', 'nova@example.org'], $this->column('SELECT email FROM invitation ORDER BY email'));

        $this->db()->executeStatement("UPDATE invitation SET contact_id = :contact WHERE email = 'nova@example.org'", ['contact' => $contact->getId()->toRfc4122()]);
        $this->db()->executeStatement('DELETE FROM contact');
        self::assertSame(['nedavna@example.org'], $this->column('SELECT email FROM invitation'), 'Nothing about a deleted contact stays.');
    }

    /** The link is still there to pass on, and the log doesn't say who it was for. */
    public function testAMailServerThatIsDownDoesNotStopAnything(): void
    {
        $this->restartWith(['MAILER_DSN' => 'smtp://127.0.0.1:1', 'MAIL_FROM' => 'cug@example.org']);
        self::assertTrue(static::getContainer()->get(MailSender::class)->isConfigured());
        $log = static::getContainer()->getParameter('kernel.logs_dir').'/test.log';
        $before = is_file($log) ? filesize($log) : 0;
        $this->invite('prav.ta.naslov@example.org', CrewRole::Viewer);
        self::assertSelectorTextContains('#invitations', 'Pošta ni bila poslana');
        $written = (string) file_get_contents($log, offset: (int) $before);
        self::assertStringContainsString('A message could not be sent', $written);
        self::assertStringNotContainsString('prav.ta.naslov', $written);
    }

    public function testInvitingAContactLinksThem(): void
    {
        $contact = $this->contact($this->head, 'sever', false, name: 'Nova Oseba')->setEmail('nova@example.org');
        $foreign = $this->contact($this->head, 'jug', true, name: 'Tuja Oseba')->setEmail('tuja@example.org');
        $this->em()->flush();
        $this->signIn($this->head);

        $invite = $this->get('/contacts/'.$contact->getId())->filter('a[href*="/invite"]')->attr('href');
        $page = $this->get((string) $invite);
        self::assertSame(['Nova Oseba', 'nova@example.org'], [$page->filter('#invitation_name')->attr('value'), $page->filter('#invitation_email')->attr('value')]);
        $this->submit('invitation', ['role' => 'editor']);
        $this->client->followRedirect();
        $link = $this->newLink();
        self::assertSame('', (string) $this->get('/crews/'.$this->crew('sever')->getId().'/invite?contact='.$foreign->getId())->filter('#invitation_email')->attr('value'), 'Another crew\'s contact.');

        $this->client->getCookieJar()->clear();
        $this->get($link);
        $this->submit('registration', ['name' => 'Nova Oseba', 'password' => self::PASSWORD]);
        self::assertSame('Nova Oseba', $this->again($contact)->getAccount()?->getName());
    }

    // Contacts who are users

    public function testAContactIsLinkedOnlyWithPeopleFromOnesOwnCrews(): void
    {
        $colleague = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $stranger = $this->user('tine', ['jug' => CrewRole::Editor]);
        $contact = $this->contact($this->head, 'sever', false, name: 'Vida Primer');
        $this->signIn($this->head);

        $page = $this->get('/contacts/'.$contact->getId().'/edit');
        self::assertStringNotContainsString('Tine', $page->filter('#contact_account')->text());
        $this->submit('contact', ['account' => $stranger->getUserIdentifier()]);
        self::assertResponseStatusCodeSame(422);
        $this->get('/contacts/'.$contact->getId().'/edit');
        $this->submit('contact', ['account' => $colleague->getUserIdentifier()]);
        self::assertResponseRedirects();

        $this->get('/contacts/'.$contact->getId());
        self::assertAnySelectorTextContains('p', 'Uporablja CUG: Vida');
        self::assertSelectorExists('#members a[href="/contacts/'.$contact->getId().'"]', (string) $this->get('/crews/'.$this->crew('sever')->getId())->html());
        $this->signIn($this->again($colleague));
        $this->get('/account');
        self::assertSelectorTextContains('#my-contacts', 'Vida Primer');
    }

    public function testAddingOneselfAsAContact(): void
    {
        $this->signIn($this->head);
        $page = $this->get('/account');
        $this->client->click($page->filter('#my-contacts a[href*="self"]')->link());
        $this->submit('contact', ['phone' => '+386 40 000 222']);
        self::assertResponseRedirects();
        self::assertSame(1, $this->rows('contact', 'account_id = :user AND phone = \'+386 40 000 222\'', ['user' => $this->head->getUserIdentifier()]));
    }

    // Ideas

    public function testAnIdeaIsSavedAndMailed(): void
    {
        $this->restartWith(['MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'cug@example.org', 'IDEAS_TO' => 'razvoj@example.org']);
        $this->signIn($this->again($this->head));
        $this->client->click($this->get('/contacts?iskano=Skrivno+Ime')->filter('footer a[href^="/ideas/new"]')->link());
        $this->submit('idea', ['message' => 'Manjka mi seznam kablov.']);

        self::assertResponseRedirects('/contacts');
        self::assertSame(['/contacts'], $this->column('SELECT page FROM idea'));
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame(['razvoj@example.org', 'vid@example.org'], [$mail->getTo()[0]->getAddress(), $mail->getReplyTo()[0]->getAddress()]);
        self::assertStringContainsString('Manjka mi seznam kablov.', (string) $mail->getTextBody());
        self::assertStringContainsString('http://localhost/contacts', (string) $mail->getTextBody());
    }

    #[TestWith(['//evil.example.org'])]
    #[TestWith(['https://evil.example.org'])]
    #[TestWith(['/contacts?q=ime'])]
    public function testAnIdeaIsSavedWithoutMailAndLeadsNowhereElse(string $page): void
    {
        $this->signIn($this->head);
        $this->get('/ideas/new?page='.urlencode($page));
        $this->submit('idea', ['message' => 'Večje črke.']);
        self::assertResponseRedirects('/');
        self::assertSame(1, $this->rows('idea', 'page IS NULL'));
        self::assertEmailCount(0);

        $this->signInToAdminView($this->user('alma', admin: true));
        $this->get('/admin/idea');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Večje črke.');
    }

    /** @return string its path */
    private function invite(string $email, CrewRole $role): string
    {
        $this->signIn($this->again($this->head));
        $this->get('/crews/'.$this->crew('sever')->getId().'/invite');
        $this->submit('invitation', ['name' => 'Nova Oseba', 'email' => $email, 'role' => $role->value]);
        self::assertResponseRedirects();
        $this->client->followRedirect();

        return $this->newLink();
    }

    private function newLink(): string
    {
        return (string) parse_url((string) $this->client->getCrawler()->filter('#invitation-link')->attr('value'), \PHP_URL_PATH);
    }
}
