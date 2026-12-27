<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Crew;
use App\Entity\User;
use App\Enum\CrewRole;
use PHPUnit\Framework\Attributes\TestWith;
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
            foreach (['/admin/user', '/admin/user/new', '/admin/user/'.$this->admin->getId().'/edit', '/admin/crew', '/admin/crew/new', '/admin/crew-membership', '/admin/crew-membership/new', '/admin/idea', '/admin/activity-entry'] as $path) {
                $page = $this->get($path);
                self::assertResponseIsSuccessful($path);
                self::assertSame($locale, $page->filter('html')->attr('lang'));
                self::assertDoesNotMatchRegularExpression('/\b(admin|activity|role|account|crew|user)\.[a-z_]+/', $page->filter('body')->text(), $path);
            }
        }
    }

    #[TestWith(['user', 'Dodaj uporabnika', 'Uredi uporabnika'])]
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

    public function testMakingACrewAndItsFirstEditor(): void
    {
        $this->get('/admin/crew/new');
        $this->submit('Crew', ['name' => 'Ekipa Jug', 'slug' => 'ekipa jug']);
        self::assertResponseStatusCodeSame(422, 'A short name has no spaces.');
        $this->submit('Crew', ['name' => 'Ekipa Jug', 'slug' => 'ekipa-jug']);
        self::assertResponseRedirects();

        $this->get('/admin/user/new');
        $crew = $this->em()->getRepository(Crew::class)->findOneBy(['slug' => 'ekipa-jug']);
        self::assertNotNull($crew);
        $good = ['name' => 'Jure Primer', 'email' => 'jure@example.org', 'active' => '1', 'newPassword' => self::PASSWORD, 'crew' => $crew->getId()->toRfc4122(), 'role' => 'viewer'];
        foreach (['newPassword' => 'kratko', 'crew' => ''] as $field => $bad) {
            $this->submit('User', [...$good, $field => $bad]);
            self::assertResponseStatusCodeSame(422, $field);
        }
        $this->submit('User', $good);
        self::assertResponseRedirects();
        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'jure@example.org']);
        self::assertNotNull($user);
        self::assertSame(CrewRole::Viewer, $user->getMembershipIn($crew)?->getRole());
        self::assertFalse($user->isAdmin());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));

        $this->get('/admin/crew-membership/'.$user->getMembershipIn($crew)->getId().'/edit');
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
        $this->get('/admin/user/new');
        $this->submit('User', ['name' => 'Druga Nina', 'email' => 'NINA@example.org', 'newPassword' => self::PASSWORD]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(2, $this->em()->getRepository(User::class)->count());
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
}
