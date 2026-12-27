<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Crew;
use App\Entity\User;
use App\Enum\CrewRole;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdministrationTest extends AppTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('alma', admin: true);
        $this->signInToAdminView($this->admin);
    }

    public function testEveryPageOpensInBothLanguages(): void
    {
        $this->venue($this->user('nina', ['sever' => CrewRole::Editor]), 'sever', true);
        foreach (['sl', 'en'] as $locale) {
            $this->again($this->admin)->setLocale($locale);
            $this->em()->flush();
            foreach (['/admin/user', '/admin/invitation', '/admin/user/'.$this->admin->getId().'/edit', '/admin/crew', '/admin/crew/new', '/admin/crew-membership', '/admin/crew-membership/new', '/admin/idea', '/admin/activity-entry'] as $path) {
                $page = $this->get($path);
                self::assertResponseIsSuccessful($path);
                self::assertSame($locale, $page->filter('html')->attr('lang'));
                self::assertDoesNotMatchRegularExpression('/\b(admin|activity|role|account|crew|user)\.[a-z_]+/', $page->filter('body')->text(), $path);
            }
        }
    }

    #[TestWith(['crew', 'Dodaj ekipo', 'Uredi ekipo'])]
    #[TestWith(['crew-membership', 'Dodaj člana ekipe', 'Uredi člana ekipe'])]
    public function testSlovenianNounsAreDeclined(string $what, string $new, string $edit): void
    {
        $admin = $this->user('ada', ['sever' => CrewRole::Editor], admin: true)->setLocale('sl');
        $this->em()->flush();
        $this->signInToAdminView($admin);

        $list = $this->get('/admin/'.$what);
        self::assertSame($new, trim($list->filter('.action-new')->text()));
        self::assertSame($edit, trim($this->client->click($list->filter('.action-edit')->link())->filter('h1')->text()));
        self::assertSame($new, trim($this->get('/admin/'.$what.'/new')->filter('h1')->text()));
    }

    public function testMakingACrewAndInvitingItsFirstMember(): void
    {
        $this->get('/admin/crew/new');
        $this->submit('Crew', ['name' => 'Ekipa Jug', 'slug' => 'ekipa jug']);
        self::assertResponseStatusCodeSame(422, 'A short name has no spaces.');
        $this->submit('Crew', ['name' => 'Ekipa Jug', 'slug' => 'ekipa-jug']);
        self::assertResponseRedirects();

        $list = $this->get('/admin/user');
        self::assertCount(0, $list->filter('.action-new'), 'Nobody else chooses a person\'s password.');
        self::assertSame('/admin/invite', $list->filter('.action-invite')->attr('href'));
        $this->client->click($list->filter('.action-invite')->link());
        self::assertSame('Povabi uporabnika', $this->client->getCrawler()->filter('h1')->text());
        self::assertSelectorTextContains('.notice', 'Ta strežnik še ne pošilja pošte');
        $crew = $this->em()->getRepository(Crew::class)->findOneBy(['slug' => 'ekipa-jug']);
        self::assertNotNull($crew);
        $good = ['name' => 'Jure Primer', 'email' => 'jure@example.org', 'crew' => $crew->getId()->toRfc4122(), 'role' => 'viewer'];
        foreach (['name' => '', 'email' => 'jure', 'crew' => ''] as $field => $bad) {
            $this->submit('invitation', [...$good, $field => $bad]);
            self::assertResponseStatusCodeSame(422, $field);
        }
        self::assertSame(0, $this->rows('invitation'));
        $this->submit('invitation', $good);
        self::assertResponseRedirects('/crews/'.$crew->getId().'#invitations');
        $link = (string) parse_url((string) $this->client->followRedirect()->filter('#invitation-link')->attr('value'), \PHP_URL_PATH);

        // Nobody is a user until they come.
        self::assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => 'jure@example.org']));
        self::assertSelectorTextContains('table', 'jure@example.org', (string) $this->get('/admin/invitation')->html());
        self::assertSelectorTextContains('table', 'Ekipa Jug');
        self::assertSame('/crews/'.$crew->getId().'#invitations', $this->client->getCrawler()->filter('.action-crew')->attr('href'));

        $this->client->getCookieJar()->clear();
        $this->get($link);
        $this->submit('registration', ['password' => self::PASSWORD]);
        self::assertResponseRedirects('/crews/'.$crew->getId());
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'jure@example.org']);
        self::assertNotNull($user);
        $membership = $user->getMembershipIn($crew);
        self::assertNotNull($membership);
        self::assertSame(['Jure Primer', CrewRole::Viewer, false], [$user->getName(), $membership->getRole(), $user->isAdmin()]);
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));

        $this->signInToAdminView($this->again($this->admin));
        $this->get('/admin/crew-membership/'.$membership->getId().'/edit');
        $role = $this->client->getCrawler()->filter('select[name="CrewMembership[role]"] option')->reduce(static fn ($option): bool => 'lahko bere in spreminja' === $option->text())->attr('value');
        $this->submit('CrewMembership', ['role' => $role]);
        self::assertResponseRedirects();
        self::assertTrue($this->again($user)->isEditorOf($this->again($crew)));
    }

    public function testTheLastAdministratorStays(): void
    {
        $edit = '/admin/user/'.$this->admin->getId().'/edit';
        foreach (['admin', 'active'] as $box) {
            $this->get($edit);
            $this->submitWithout('User', $box);
            self::assertResponseStatusCodeSame(422, $box);
        }
        self::assertTrue($this->again($this->admin)->isAdmin());
        self::assertTrue($this->again($this->admin)->isActive());

        $this->user('drago', admin: true);
        $this->get($edit);
        $this->submitWithout('User', 'admin');
        self::assertResponseRedirects();
        self::assertFalse($this->again($this->admin)->isAdmin());
    }

    public function testTwoLocalAccountsCannotShareAnAddress(): void
    {
        $this->user('nina');
        $other = $this->user('druga');
        $this->get('/admin/user/'.$other->getId().'/edit');
        $this->submit('User', ['email' => 'NINA@example.org']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('druga@example.org', $this->again($other)->getEmail());
    }

    /** The letter goes out from here as from a crew's own page. */
    public function testAnInvitationFromHereIsMailed(): void
    {
        $crew = $this->crew('sever');
        $this->restartWith(['MAILER_DSN' => 'failover(null://null null://null)', 'MAIL_FROM' => 'cug@example.org']);
        $this->signInToAdminView($this->again($this->admin));
        self::assertCount(0, $this->get('/admin/invite')->filter('.notice'));
        $this->submit('invitation', ['name' => 'Jure', 'email' => 'jure@example.org', 'crew' => $crew->getId()->toRfc4122(), 'role' => 'admin', 'note' => 'Vodil boš ekipo.']);

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame(['"Jure" <jure@example.org>', 'alma@example.org'], [$mail->getTo()[0]->toString(), $mail->getReplyTo()[0]->getAddress()]);
        self::assertStringContainsString('v ekipo Ekipa Sever', (string) $mail->getTextBody());
        self::assertStringContainsString('Vodil boš ekipo.', (string) $mail->getTextBody());
    }

    public function testUsersAreOnlyInvited(): void
    {
        $this->get('/admin/user/new');
        self::assertResponseStatusCodeSame(403);
        $this->client->getCookieJar()->clear();
        $this->signIn($this->user('eva', ['sever' => CrewRole::Administrator]));
        foreach (['/admin/invite', '/admin/invitation'] as $path) {
            $this->get($path);
            self::assertResponseStatusCodeSame(403, 'Whoever leads a crew invites on its own page.');
        }
    }

    public function testThePasswordStaysWhenLeftEmpty(): void
    {
        $user = $this->user('nina');
        $hash = $user->getPassword();
        $this->get('/admin/user/'.$user->getId().'/edit');
        $this->submit('User', ['name' => 'Nina Nova', 'newPassword' => '']);
        self::assertResponseRedirects();

        $user = $this->again($user);
        self::assertSame(['Nina Nova', $hash], [$user->getName(), $user->getPassword()]);
    }

    public function testUsersAndCrewsAreNeverDeleted(): void
    {
        $before = $this->fingerprint();
        foreach (['user' => $this->admin, 'crew' => $this->crew('sever')] as $type => $record) {
            $before = $this->fingerprint();
            $this->client->request('POST', '/admin/'.$type.'/'.$record->getId().'/delete');
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame($before, $this->fingerprint());
    }

    /** 27. 12. 2026, 14:30 in every language, and in the site's time zone. */
    public function testDatesAndTimes(): void
    {
        $this->restartWith(['APP_TIMEZONE' => 'Europe/Ljubljana']);
        $admin = $this->user('ana', ['sever' => CrewRole::Editor], admin: true);
        $show = $this->show($admin, 'sever', false);
        $this->performance($show, $this->venue($admin, 'sever', true), '2026-03-12', '2026-03-14');
        $this->db()->executeStatement("UPDATE activity_entry SET occurred_at = '2026-12-27 23:05:42'");
        $this->db()->executeStatement("UPDATE show SET updated_at = '2026-12-27 23:05:42'");
        $this->signInToAdminView($admin);

        foreach (['sl', 'en'] as $language) {
            $this->client->getCookieJar()->set(new Cookie('language', $language));
            self::assertStringContainsString('28. 12. 2026, 00:05', $this->get('/admin/activity-entry')->filter('table')->text());
            $page = $this->get('/shows/'.$show->getId())->filter('main')->text();
            self::assertStringContainsString('12. 3. – 14. 3. 2026', $page);
            self::assertStringContainsString('28. 12. 2026', $page);
        }
    }
}
