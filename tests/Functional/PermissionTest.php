<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Crew;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueContact;
use App\Entity\VenueFeedback;
use App\Enum\CrewRole;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Routing\RouterInterface;

/** Sends the requests directly, as somebody would who ignores that the buttons aren't there. */
final class PermissionTest extends AppTestCase
{
    /** Routes that change something and are open to more people, and why. Every other one is tried below. */
    private const array OPEN_ON_PURPOSE = [
        'app_login' => 'signing in',
        'app_logout' => 'signing out',
        'app_preference' => 'own language and theme',
        'app_account' => 'own password',
        'app_oidc_unlink' => 'own single sign-on link',
        'app_feedback_current' => 'anybody who sees a venue may say that it is still current',
        'app_feedback_changed' => 'anybody who sees a venue may report a change',
        'app_venue_new' => 'private venues of their own, see testAViewerOnlyKeepsPrivateRecords',
        'app_contact_new' => 'the same for contacts',
        'app_venue_contact_new' => 'the same for contacts',
        'app_venue_contact_add' => 'only contacts they may change, see testNobodyLinksAContactThatIsNotTheirs',
        'app_attachment_new' => 'the same for files',
    ];

    #[TestWith(['viewer of the crew'])]
    #[TestWith(['editor of another crew'])]
    #[TestWith(['nobody signed in'])]
    public function testNobodyElseChangesACrewsRecords(string $who): void
    {
        [$editor, $shared, $private] = $this->records();
        $targets = [...$this->targets($editor, $shared), ...$this->targets($editor, $private)];
        $user = match ($who) {
            'viewer of the crew' => $this->user('viewer', ['north' => CrewRole::Viewer]),
            'editor of another crew' => $this->user('stranger', ['south' => CrewRole::Editor]),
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
            $this->client->request('POST', $path, ['_token' => $token, 'confirm' => 'Gledališče Primer']);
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
        $this->signIn($this->user('viewer', ['north' => CrewRole::Viewer]));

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
        $viewer = $this->user('viewer', ['north' => CrewRole::Viewer]);
        $crew = $this->crew('north')->getId()->toRfc4122();
        $this->signIn($viewer);

        $this->get('/venues/new');
        self::assertCount(0, $this->client->getCrawler()->filter('[name="venue[scope][everyone]"]'));
        $this->submit('venue', ['name' => 'Forged for the crew', 'scope' => ['keeper' => $crew]]);
        self::assertResponseStatusCodeSame(422);

        $this->get('/venues/new');
        $this->submit('venue', ['name' => 'Forged for everyone', 'scope' => ['everyone' => '1']]);
        self::assertResponseStatusCodeSame(422);

        $this->get('/venues/new');
        $this->submit('venue', ['name' => 'My own notes']);
        self::assertResponseStatusCodeSame(303);

        self::assertSame(['My own notes'], $this->db()->fetchFirstColumn('SELECT name FROM venue'));
        self::assertSame(['owner'], $this->db()->fetchFirstColumn('SELECT visibility FROM venue'));
    }

    public function testNobodyLinksAContactThatIsNotTheirs(): void
    {
        [$editor, $shared] = $this->records();
        $contact = $this->contact($editor, 'north', true, name: 'Visible To Everyone');
        $this->signIn($this->user('stranger', ['south' => CrewRole::Editor]));

        $this->get('/venues/'.$shared->getId().'/contacts/add');
        $this->submit('venue_contact', ['contact' => $contact->getId()->toRfc4122(), 'role' => 'Forged']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->db()->fetchOne("SELECT count(*) FROM venue_contact WHERE role = 'Forged'"));
    }

    public function testAnEditorCannotHandARecordToAnotherCrew(): void
    {
        [$editor, $shared] = $this->records();
        $south = $this->crew('south')->getId()->toRfc4122();
        $this->signIn($editor);

        $this->get('/venues/'.$shared->getId().'/edit');
        $this->submit('venue', ['scope' => ['keeper' => $south]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('north', $this->again($shared)->getCrew()?->getSlug());
    }

    public function testAdministrationIsForAdministrators(): void
    {
        $user = $this->user('editor', ['north' => CrewRole::Editor]);
        $this->signIn($user);
        $before = $this->fingerprint();
        $tried = 0;
        foreach (static::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin')) {
                continue;
            }
            $path = str_replace(['{entityId}', '{name}'], [$user->getId()->toRfc4122(), 'x'], $route->getPath());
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
        $mine = $this->venue($editor, null, false, 'Only mine');
        $this->signIn($this->user('admin', admin: true));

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
        foreach (['/', '/venues/'.$shared->getId(), '/contacts', '/search?q=a', '/account', '/admin'] as $path) {
            $this->get($path);
            self::assertResponseRedirects('http://localhost/login', 302, $path);
        }
    }

    /** @return array{User, Venue, Venue} an editor of the crew "north", a venue shared with everyone, and one that isn't */
    private function records(): array
    {
        $editor = $this->user('editor', ['north' => CrewRole::Editor]);

        return [$editor, $this->venue($editor, 'north', true), $this->venue($editor, 'north', false)];
    }

    /** @return list<array{string, string}> route and path, for every route that changes something about this venue */
    private function targets(User $editor, Venue $venue): array
    {
        $contact = $this->contact($editor, 'north', false, $venue);
        $link = $this->em()->getRepository(VenueContact::class)->findOneBy(['contact' => $contact]);
        $item = $this->equipment($venue);
        $file = $this->attachment($venue, $editor, 'north', false);
        $feedback = VenueFeedback::somethingChanged($venue)->setMessage('The winch is broken.');
        $this->em()->persist($feedback);
        $this->em()->flush();
        \assert(null !== $link);

        $targets = [
            ['app_venue_edit', '/venues/'.$venue->getId().'/edit'],
            ['app_space_new', '/venues/'.$venue->getId().'/spaces/new'],
            ['app_space_edit', '/spaces/'.$venue->getActiveSpaces()[0]->getId().'/edit'],
            ['app_equipment_new', '/venues/'.$venue->getId().'/equipment/new'],
            ['app_equipment_edit', '/equipment/'.$item->getId().'/edit'],
            ['app_equipment_checked', '/equipment/'.$item->getId().'/checked'],
            ['app_contact_edit', '/contacts/'.$contact->getId().'/edit'],
            ['app_venue_contact_edit', '/venue-contacts/'.$link->getId().'/edit'],
            ['app_venue_contact_remove', '/venue-contacts/'.$link->getId().'/remove'],
            ['app_attachment_show', '/files/'.$file->getId()],
            ['app_attachment_edit', '/files/'.$file->getId().'/edit'],
            ['app_feedback_resolve', '/feedback/'.$feedback->getId().'/accept'],
            ['app_feedback_resolve', '/feedback/'.$feedback->getId().'/dismiss'],
        ];
        foreach (['venue' => $venue, 'space' => $venue->getActiveSpaces()[0], 'equipment' => $item, 'contact' => $contact, 'file' => $file] as $type => $record) {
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
