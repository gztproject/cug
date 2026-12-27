<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueClaim;
use App\Enum\CrewRole;

/** A crew says that a venue is theirs, an administrator confirms it. */
final class VenueOwnerTest extends AppTestCase
{
    use AppClientTrait;

    private User $keeper;
    private User $owner;
    private User $admin;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keeper = $this->user('eva', ['sever' => CrewRole::Editor]);
        $this->owner = $this->user('olga', ['dom' => CrewRole::Administrator]);
        $this->admin = $this->user('alma', admin: true);
        $this->venue = $this->venue($this->keeper, 'sever', true);
    }

    public function testAConfirmedOwnerKeepsTheVenueAndOthersKeepTheirRecords(): void
    {
        $show = $this->show($this->keeper, 'sever', false);
        $this->performance($show, $this->venue);
        $patch = $this->patch($this->venue, $this->keeper, 'sever', false);
        $this->claim();
        self::assertSame('sever', $this->again($this->venue)->getCrew()?->getSlug(), 'A claim alone changes nothing.');

        $this->decide('confirm');
        $venue = $this->again($this->venue);
        self::assertSame(['dom', 'dom', true], [$venue->getCrew()?->getSlug(), $venue->getOwningCrew()?->getSlug(), $venue->isVisibleToEveryone()]);

        $this->signIn($this->again($this->owner));
        $page = $this->get('/venues/'.$venue->getId().'/edit');
        self::assertCount(0, $page->filter('[name^="venue[scope]"]'), 'It can\'t be hidden or handed over.');
        $this->submit('venue', ['name' => 'Dom Primer']);
        self::assertResponseRedirects();
        self::assertSelectorTextContains('#venues', 'Dom Primer', (string) $this->get('/crews/'.$this->crew('dom')->getId())->html());

        $this->signIn($this->again($this->keeper));
        $this->get('/venues/'.$venue->getId().'/edit');
        self::assertResponseStatusCodeSame(403);
        $this->get('/venues/'.$venue->getId());
        self::assertSelectorTextContains('.venue-head', 'Ekipa Dom');
        self::assertSelectorTextContains('#shows', $show->getTitle());
        self::assertSelectorTextContains('#patches', $patch->getName());
        $this->get('/patches/'.$patch->getId().'/edit');
        self::assertResponseIsSuccessful();
    }

    public function testRefusingChangesNothing(): void
    {
        $this->claim();
        $this->decide('refuse');
        self::assertSame('sever', $this->again($this->venue)->getCrew()?->getSlug());
        self::assertNull($this->again($this->venue)->getOwningCrew());
        self::assertSame(['refused'], $this->column('SELECT status FROM venue_claim'));
    }

    public function testOneOwnerAnswersTheOtherClaims(): void
    {
        $other = $this->user('oto', ['zavod' => CrewRole::Administrator]);
        $this->em()->persist(new VenueClaim($this->venue, $this->crew('zavod')));
        $this->em()->flush();
        $this->claim();
        $this->signInToAdminView($this->again($this->admin));
        $page = $this->get('/admin/venue-claims');
        self::assertCount(2, $page->filter('form[action$="/confirm"]'));
        $dom = $this->em()->getRepository(VenueClaim::class)->findOneBy(['crew' => $this->crew('dom')]);
        $this->client->submit($page->filter('form[action="/venue-claims/'.$dom?->getId().'/confirm"]')->form());
        self::assertResponseRedirects('/admin/venue-claims');

        self::assertSame(['confirmed', 'refused'], $this->column('SELECT status FROM venue_claim ORDER BY status'));
        $this->signIn($this->again($other));
        $this->get('/venues/'.$this->venue->getId().'/claim');
        self::assertResponseStatusCodeSame(403, 'It has an owner.');
    }

    public function testWhoMayClaimWhat(): void
    {
        $private = $this->venue($this->owner, 'dom', false, 'Skrito');
        $this->signIn($this->again($this->keeper));
        $page = $this->get('/venues/'.$this->venue->getId());
        self::assertCount(0, $page->filter('a[href$="/claim"]'), 'Only for whoever leads a crew.');
        $this->get('/venues/'.$this->venue->getId().'/claim');
        self::assertResponseStatusCodeSame(403);

        $this->signIn($this->again($this->owner));
        $this->get('/venues/'.$private->getId().'/claim');
        self::assertResponseStatusCodeSame(403, 'An administrator couldn\'t look at it.');
        $this->get('/venues/'.$this->venue->getId().'/claim');
        $this->submit('venue_claim', ['crew' => $this->crew('sever')->getId()->toRfc4122()]);
        self::assertResponseStatusCodeSame(422, 'Not for somebody else\'s crew.');
    }

    public function testAClaimIsMadeOnceAndCanBeWithdrawn(): void
    {
        $this->claim();
        $page = $this->get('/venues/'.$this->venue->getId());
        self::assertCount(0, $page->filter('a[href$="/claim"]'));
        $this->get('/venues/'.$this->venue->getId().'/claim');
        self::assertResponseRedirects('/venues/'.$this->venue->getId());

        $this->client->submit($page->filter('form[action$="/withdraw"]')->form());
        self::assertSame(0, $this->rows('venue_claim'));
    }

    public function testAVenueThatIsNoLongerSharedCannotBeConfirmed(): void
    {
        $this->claim();
        $this->db()->executeStatement("UPDATE venue SET visibility = 'crew'");
        $this->decide('confirm');
        self::assertNull($this->again($this->venue)->getOwningCrew());
        self::assertSame(['open'], $this->column('SELECT status FROM venue_claim'));
    }

    public function testOwnershipCanBeTakenBack(): void
    {
        $this->venue->confirmOwner($this->crew('dom'), new \DateTimeImmutable());
        $this->em()->flush();
        $this->signIn($this->again($this->keeper));
        self::assertCount(0, $this->get('/venues/'.$this->venue->getId())->filter('form[action$="/release"]'));

        $this->signIn($this->again($this->owner));
        $this->client->submit($this->get('/venues/'.$this->venue->getId())->filter('form[action$="/release"]')->form());
        $venue = $this->again($this->venue);
        self::assertSame([null, 'dom'], [$venue->getOwningCrew(), $venue->getCrew()?->getSlug()]);
    }

    public function testAppsLearnWhoseTheVenueIs(): void
    {
        $tokens = $this->connect($this->keeper);
        self::assertSame(200, $this->api($tokens, '/venues/'.$this->venue->getId()));
        self::assertNull($this->value('owned_by'));
        $this->again($this->venue)->confirmOwner($this->crew('dom'), new \DateTimeImmutable());
        $this->em()->flush();
        $this->api($tokens, '/venues/'.$this->venue->getId());
        self::assertSame('Ekipa Dom', $this->value('owned_by'));
    }

    private function claim(): void
    {
        $this->signIn($this->again($this->owner));
        $this->client->click($this->get('/venues/'.$this->venue->getId())->filter('a[href$="/claim"]')->link());
        $this->submit('venue_claim', ['note' => 'Smo upravitelj doma.']);
        self::assertResponseRedirects('/venues/'.$this->venue->getId());
    }

    private function decide(string $decision): void
    {
        $this->signInToAdminView($this->again($this->admin));
        self::assertSelectorTextContains('#admin-view', 'Čaka 1 zahtevek', (string) $this->get('/account')->html());
        $this->client->submit($this->get('/admin/venue-claims')->filter('form[action$="/'.$decision.'"]')->form());
        self::assertResponseRedirects('/admin/venue-claims');
    }
}
