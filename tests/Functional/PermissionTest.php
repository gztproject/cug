<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AppRelease\AppReleases;
use App\Entity\Crew;
use App\Entity\IncomingEvent;
use App\Entity\Invitation;
use App\Entity\ShowContact;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueClaim;
use App\Entity\VenueContact;
use App\Entity\VenueFeedback;
use App\Entity\VenueImport;
use App\Entity\VenueLink;
use App\Enum\CrewRole;
use App\Tests\Support\FakeCalendars;
use App\Tests\Support\SampleExchange;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Routing\RouterInterface;

/** Sends the requests directly, as somebody would who ignores that the buttons aren't there. */
final class PermissionTest extends AppTestCase
{
    /** Routes that change something and are open to more people, and why. Every other one is tried below. */
    private const array OPEN_ON_PURPOSE = [
        'app_login' => 'signing in',
        'app_login_forgotten' => 'a link for whoever forgot their password, see LoginTest',
        'app_logout' => 'signing out',
        'app_preference' => 'own language and theme',
        'app_account' => 'own password',
        'app_avatar_remove' => 'only their own picture, see AvatarTest',
        'app_oidc_unlink' => 'own single sign-on link',
        'app_feedback_current' => 'anybody who sees a venue may say that it is still current',
        'app_feedback_changed' => 'anybody who sees a venue may report a change',
        'app_venue_new' => 'private venues of their own, see testAViewerOnlyKeepsPrivateRecords',
        'app_contact_new' => 'the same for contacts',
        'app_venue_contact_new' => 'the same for contacts',
        'app_venue_contact_add' => 'only contacts they may change, see testNobodyLinksAContactThatIsNotTheirs',
        'app_venue_attachment_new' => 'the same for files',
        'app_patch_new' => 'the same for patches',
        'app_device_disconnect' => 'only for one\'s own devices, see AppSignInTest',
        'app_show_new' => 'the same for shows',
        'app_event_new' => 'the same for what happens only once, at a venue that they can see',
        'app_show_contact_new' => 'as at a venue, see testNobodyPutsAnythingAtAShowTheyCannotSee',
        'app_show_contact_add' => 'as at a venue',
        'app_show_attachment_new' => 'as at a venue',
        'app_performance_attachment_new' => 'as at a venue',
        'app_invitation_accept' => 'whoever has the link, see CrewTest',
        'app_invitation_join' => 'whoever has the link, see CrewTest',
        'app_idea_new' => 'anybody may have one',
        'app_share' => 'stores nothing, see PhoneTest',
        'app_show_letter' => 'whoever sees a show may send what they see of it, see LetterTest',
        'app_venue_letter' => 'the same for venues',
        'app_library_open' => 'their own account at GDTF Share, see FixtureLibraryTest',
        'app_library_close' => 'the same',
        'app_venue_export' => 'changes nothing, and only offers what they see, see ExchangeTest',
        'app_venue_import' => 'the same as a new venue, see ExchangeTest',
        'app_mcp' => 'nobody without a token of its own, see McpSignInTest, and it changes nothing by itself, see HandInTest',
        'app_calendar_link_new' => 'only one\'s own, see CalendarTest',
        'app_calendar_link_remove' => 'only one\'s own, see CalendarTest',
        'app_push_on' => 'only for one\'s own browser, see NotificationTest',
        'app_push_off' => 'the same',
        'app_push_test' => 'the same',
        'app_venue_locate' => 'looks an address up and changes nothing',
        'app_assignment_answer' => 'only one\'s own yes or no, see AnswerTest',
        'app_account_notices' => 'what one is told oneself, see NoticeTest',
        'app_contact_claim' => 'only whoever the crew entered without an account, see AnswerTest',
    ];

    #[TestWith(['viewer of the crew'])]
    #[TestWith(['editor of another crew'])]
    #[TestWith(['nobody signed in'])]
    public function testNobodyElseChangesACrewsRecords(string $who): void
    {
        [$editor, $shared, $private] = $this->records();
        $targets = [...$this->targets($editor, $shared), ...$this->targets($editor, $private)];
        $user = match ($who) {
            'viewer of the crew' => $this->user('vida', ['sever' => CrewRole::Viewer]),
            'editor of another crew' => $this->user('tine', ['jug' => CrewRole::Editor]),
            default => null,
        };
        $token = 'none';
        if (null !== $user) {
            $this->signIn($user);
            $token = $this->actionToken($shared);
        }
        $before = $this->fingerprint();

        $tried = [];
        foreach ($targets as [$route, $path]) {
            $tried[$route] = true;
            $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'Gledališče Primer'], server: ['HTTP_X_TOKEN' => $token]);
            $status = $this->client->getResponse()->getStatusCode();
            if (null === $user) {
                self::assertSame(302, $status, $path);
                self::assertResponseRedirects('http://localhost/login');
            } else {
                self::assertContains($status, [403, 404], $route.' '.$path);
            }
        }

        self::assertSame($before, $this->fingerprint());
        $this->assertNoRouteIsForgotten(array_keys($tried));
    }

    public function testAViewerSeesNoWayToChangeAnything(): void
    {
        [$editor, , $private] = $this->records();
        $this->targets($editor, $private);
        $this->signIn($this->user('vida', ['sever' => CrewRole::Viewer]));

        $page = $this->get('/venues/'.$private->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#equipment', 'Source Four');
        self::assertSelectorTextContains('#contacts', 'Izmišljena Oseba');
        self::assertCount(0, $page->filter('a[href*="/edit"], form[action*="/records/"], form[action*="/feedback/"], a[href*="/delete"], a[href*="/equipment/new"]'));

        $this->get('/venues/'.$private->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
    }

    /** A viewer may keep notes for themselves, but can't put anything where others see it. */
    public function testAViewerOnlyKeepsPrivateRecords(): void
    {
        $viewer = $this->user('vida', ['sever' => CrewRole::Viewer]);
        $crew = $this->crew('sever')->getId()->toRfc4122();
        $this->signIn($viewer);

        $this->get('/venues/new');
        self::assertCount(0, $this->client->getCrawler()->filter('[name="venue[scope][everyone]"]'));
        $this->submit('venue', ['name' => 'Podtaknjeno ekipi', 'scope' => ['keeper' => $crew]]);
        self::assertResponseStatusCodeSame(422);

        $this->get('/venues/new');
        $this->submit('venue', ['name' => 'Podtaknjeno vsem', 'scope' => ['everyone' => '1']]);
        self::assertResponseStatusCodeSame(422);

        $this->get('/venues/new');
        $this->submit('venue', ['name' => 'Moji zapiski']);
        self::assertResponseStatusCodeSame(303);

        self::assertSame(['Moji zapiski'], $this->db()->fetchFirstColumn('SELECT name FROM venue'));
        self::assertSame(['owner'], $this->db()->fetchFirstColumn('SELECT visibility FROM venue'));
    }

    public function testNobodyLinksAContactThatIsNotTheirs(): void
    {
        [$editor, $shared] = $this->records();
        $contact = $this->contact($editor, 'sever', true, name: 'Vidna Vsem');
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        $this->get('/venues/'.$shared->getId().'/contacts/add');
        $this->submit('contact_link', ['contact' => $contact->getId()->toRfc4122(), 'role' => 'Ponaredek']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->rows('venue_contact', "role = 'Ponaredek'"));
    }

    /** Files and contacts of one's own are welcome at a shared show or performance, but nowhere else. */
    public function testNobodyPutsAnythingAtAShowTheyCannotSee(): void
    {
        [$editor, $shared, $private] = $this->records();
        $open = $this->show($editor, 'sever', true);
        $closed = $this->show($editor, 'sever', false);
        $paths = [
            '/shows/'.$closed->getId() => 404,
            '/performances/'.$this->performance($closed, $shared)->getId() => 404,
            '/performances/'.$this->performance($open, $private)->getId() => 404,
            '/shows/'.$open->getId() => 200,
            '/performances/'.$this->performance($open, $shared)->getId() => 200,
        ];
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        foreach ($paths as $path => $status) {
            foreach (str_starts_with($path, '/shows') ? ['', '/files/new', '/contacts/new', '/contacts/add'] : ['', '/files/new'] as $page) {
                $this->get($path.$page);
                self::assertResponseStatusCodeSame($status, $path.$page);
            }
        }
    }

    public function testAnEditorCannotHandARecordToAnotherCrew(): void
    {
        [$editor, $shared] = $this->records();
        $south = $this->crew('jug')->getId()->toRfc4122();
        $this->signIn($editor);

        $this->get('/venues/'.$shared->getId().'/edit');
        $this->submit('venue', ['scope' => ['keeper' => $south]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('sever', $this->again($shared)->getCrew()?->getSlug());
    }

    public function testAdministrationIsForAdministrators(): void
    {
        $user = $this->user('eva', ['sever' => CrewRole::Editor]);
        $this->signIn($user);
        $before = $this->fingerprint();
        $tried = 0;
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin')) {
                continue;
            }
            $path = str_replace(['{entityId}', '{id}', '{name}'], [$user->getId()->toRfc4122(), $user->getId()->toRfc4122(), 'x'], $route->getPath());
            foreach ($route->getMethods() ?: ['GET', 'POST'] as $method) {
                $this->client->request($method, $path);
                self::assertResponseStatusCodeSame(403, $method.' '.$name);
                ++$tried;
            }
        }

        self::assertGreaterThan(20, $tried);
        self::assertSame($before, $this->fingerprint());
    }

    /** Administrators look after users and crews. That doesn't open other people's private records. */
    public function testAnAdministratorDoesNotSeePrivateRecords(): void
    {
        [$editor, $shared, $private] = $this->records();
        $mine = $this->venue($editor, null, false, 'Samo moje');
        $this->signInToAdminView($this->user('alma', admin: true));

        foreach ([$private, $mine] as $venue) {
            $this->get('/venues/'.$venue->getId());
            self::assertResponseStatusCodeSame(404);
            $this->client->request('POST', '/records/venue/'.$venue->getId().'/delete');
            self::assertResponseStatusCodeSame(404);
        }
        $this->get('/venues/'.$shared->getId());
        self::assertResponseIsSuccessful();
    }

    public function testNothingIsVisibleWithoutSigningIn(): void
    {
        [, $shared] = $this->records();
        foreach (['/', '/venues/'.$shared->getId(), '/shows', '/contacts', '/search?q=a', '/account', '/admin'] as $path) {
            $this->get($path);
            self::assertResponseRedirects('http://localhost/login', 302, $path);
        }
    }

    /** @return array{User, Venue, Venue} an editor of the crew "sever", a venue shared with everyone, and one that isn't */
    private function records(): array
    {
        $editor = $this->user('eva', ['sever' => CrewRole::Editor]);

        return [$editor, $this->venue($editor, 'sever', true), $this->venue($editor, 'sever', false)];
    }

    /** @return list<array{string, string}> route and path, for every route that changes something about this venue */
    private function targets(User $editor, Venue $venue): array
    {
        $contact = $this->contact($editor, 'sever', false, $venue);
        $link = $this->em()->getRepository(VenueContact::class)->findOneBy(['contact' => $contact]);
        $item = $this->equipment($venue);
        $seating = $this->plan($venue);
        $file = $this->attachment($venue, $editor, 'sever', false);
        $patch = $this->patch($venue, $editor, 'sever', $venue->isVisibleToEveryone());
        $feedback = VenueFeedback::somethingChanged($venue)->setMessage('Vitel je pokvarjen.');
        $this->em()->persist($feedback);
        $this->em()->flush();
        \assert(null !== $link);
        $show = $this->show($editor, 'sever', $venue->isVisibleToEveryone(), 'Gledališče Primer');
        $performance = $this->performance($show, $venue);
        $showContact = $this->contact($editor, 'sever', false, $show);
        $showLink = $this->em()->getRepository(ShowContact::class)->findOneBy(['contact' => $showContact]);
        \assert(null !== $showLink);

        $crew = $this->crew('sever')->setCalendarEnabled(true);
        $membership = $editor->getMembershipIn($crew);
        $invitation = new Invitation($crew)->setName('Nova Oseba')->setEmail(uniqid().'@example.org');
        $invitation->renew(new \DateTimeImmutable());
        $claim = new VenueClaim($venue, $crew);
        $sourceLink = new VenueLink($venue)->setTitle('Tloris')->setUrl('https://example.org/tloris.pdf');
        $import = $this->em()->getRepository(VenueImport::class)->findOneBy(['user' => $editor]) ?? new VenueImport($editor, SampleExchange::json(), new \DateTimeImmutable());
        $this->em()->persist($sourceLink);
        $this->em()->persist($import);
        $this->em()->persist($invitation);
        $this->em()->persist($claim);
        $this->em()->flush();
        \assert(null !== $membership);
        $release = static::getContainer()->get(AppReleases::class)->add('0.1.'.$this->rows('app_release'), SampleFiles::upload('unbound512.apk', SampleFiles::apk()));

        $source = $this->sharedCalendar($editor, 'sever', FakeCalendars::put(uniqid(), "UID:a\nSUMMARY:Gledališče Primer\nDTSTART:".new \DateTimeImmutable('+2 weeks')->format('Ymd\THis')));
        $incoming = $this->em()->getRepository(IncomingEvent::class)->findOneBy(['calendar' => $source]);
        \assert(null !== $incoming);

        $targets = [
            ['app_calendar_source_new', '/calendar/sources/new/'.$crew->getId()],
            ['app_calendar_source_edit', '/calendar/sources/'.$source->getId().'/edit'],
            ['app_calendar_source_read', '/calendar/sources/'.$source->getId().'/read'],
            ['app_calendar_source_remove', '/calendar/sources/'.$source->getId().'/remove'],
            ['app_calendar_incoming_confirm_clear', '/calendar/incoming/confirm'],
            ['app_calendar_incoming_review', '/calendar/incoming/'.$incoming->getId()],
            ['app_calendar_incoming_confirm', '/calendar/incoming/'.$incoming->getId().'/confirm'],
            ['app_calendar_incoming_reject', '/calendar/incoming/'.$incoming->getId().'/reject'],
            ['app_calendar_incoming_archive', '/calendar/incoming/'.$incoming->getId().'/archive'],
            ['app_calendar_incoming_restore', '/calendar/incoming/'.$incoming->getId().'/restore'],
            ['app_admin_view', '/account/administrator-view/on'],
            ['app_crew_edit', '/crews/'.$crew->getId().'/edit'],
            ['app_membership_edit', '/memberships/'.$membership->getId().'/edit'],
            ['app_membership_remove', '/memberships/'.$membership->getId().'/remove'],
            ['app_invitation_new', '/crews/'.$crew->getId().'/invite'],
            ['app_admin_invite', '/admin/invite'],
            ['app_admin_mail', '/admin/mail'],
            ['app_admin_unbound', '/admin/unbound512'],
            ['app_admin_unbound_delete', '/admin/unbound512/'.$release->getId().'/delete'],
            ['app_invitation_renew', '/invitations/'.$invitation->getId().'/renew'],
            ['app_invitation_withdraw', '/invitations/'.$invitation->getId().'/withdraw'],
            ['app_claim_new', '/venues/'.$venue->getId().'/claim'],
            ['app_claim_withdraw', '/venue-claims/'.$claim->getId().'/withdraw'],
            ['app_claim_decide', '/venue-claims/'.$claim->getId().'/confirm'],
            ['app_venue_release', '/venues/'.$venue->getId().'/release'],
            ['app_venue_edit', '/venues/'.$venue->getId().'/edit'],
            ['app_venue_link_new', '/venues/'.$venue->getId().'/links/new'],
            ['app_venue_link_edit', '/venue-links/'.$sourceLink->getId().'/edit'],
            ['app_venue_link_remove', '/venue-links/'.$sourceLink->getId().'/remove'],
            ['app_venue_import_preview', '/venues/import/'.$import->getId()],
            ['app_venue_import_cancel', '/venues/import/'.$import->getId().'/cancel'],
            ['app_space_new', '/venues/'.$venue->getId().'/spaces/new'],
            ['app_space_edit', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/edit'],
            ['app_space_bars', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/bars'],
            ['app_space_bars_preview', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/bars/preview'],
            ['app_seating_new', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/seating/new'],
            ['app_seating_preview', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/seating/preview'],
            ['app_seating_edit', '/seating/'.$seating->getId().'/edit'],
            ['app_equipment_import', '/venues/'.$venue->getId().'/equipment/import'],
            ['app_equipment_import_save', '/venues/'.$venue->getId().'/equipment/import/save'],
            ['app_equipment_new', '/venues/'.$venue->getId().'/equipment/new'],
            ['app_equipment_edit', '/equipment/'.$item->getId().'/edit'],
            ['app_equipment_checked', '/equipment/'.$item->getId().'/checked'],
            ['app_equipment_sort', '/equipment/'.$item->getId().'/kind'],
            ['app_contact_edit', '/contacts/'.$contact->getId().'/edit'],
            ['app_venue_contact_edit', '/venue-contacts/'.$link->getId().'/edit'],
            ['app_venue_contact_remove', '/venue-contacts/'.$link->getId().'/remove'],
            ['app_show_edit', '/shows/'.$show->getId().'/edit'],
            ['app_show_contact_edit', '/show-contacts/'.$showLink->getId().'/edit'],
            ['app_show_contact_remove', '/show-contacts/'.$showLink->getId().'/remove'],
            ['app_performance_new', '/shows/'.$show->getId().'/performances/new'],
            ['app_performance_bulk', '/shows/'.$show->getId().'/performances/bulk'],
            ['app_performance_edit', '/performances/'.$performance->getId().'/edit'],
            ['app_performance_people', '/performances/'.$performance->getId().'/people'],
            ['app_performance_person', '/performances/'.$performance->getId().'/people/'.$editor->getId()],
            ['app_attachment_show', '/files/'.$file->getId()],
            ['app_attachment_edit', '/files/'.$file->getId().'/edit'],
            ['app_patch_show', '/patches/'.$patch->getId()],
            ['app_patch_edit', '/patches/'.$patch->getId().'/edit'],
            ['app_patch_heads_publish', '/patches/'.$patch->getId().'/heads'],
            ['app_feedback_resolve', '/feedback/'.$feedback->getId().'/accept'],
            ['app_feedback_resolve', '/feedback/'.$feedback->getId().'/dismiss'],
        ];
        foreach (['venue' => $venue, 'space' => $venue->getActiveSpaces()[0], 'equipment' => $item, 'contact' => $contact, 'file' => $file, 'patch' => $patch, 'seating' => $seating, 'show' => $show, 'performance' => $performance] as $type => $record) {
            foreach (['archive', 'restore', 'delete'] as $action) {
                $targets[] = ['app_record_'.$action, '/records/'.$type.'/'.$record->getId().'/'.$action];
            }
        }

        return $targets;
    }

    /** @param list<string> $tried */
    private function assertNoRouteIsForgotten(array $tried): void
    {
        $changing = [];
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            $methods = $route->getMethods();
            if (str_starts_with($name, 'app_') && ([] === $methods || [] !== array_diff($methods, ['GET', 'HEAD']))) {
                $changing[] = $name;
            }
        }
        $covered = [...$tried, ...array_keys(self::OPEN_ON_PURPOSE)];
        sort($changing);
        sort($covered);
        self::assertSame($changing, $covered, 'Add new routes that change something to targets(), or to OPEN_ON_PURPOSE with a reason.');
    }
}
