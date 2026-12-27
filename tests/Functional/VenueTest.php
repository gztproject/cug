<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;

/** The everyday work, through the real forms. */
final class VenueTest extends AppTestCase
{
    public function testAVenueIsFilledInAndFound(): void
    {
        $this->signIn($this->user('nina', ['sever' => CrewRole::Editor]));

        $this->get('/venues/new');
        $this->submit('venue', [
            'name' => 'Gledališče Škofja Loka', 'address' => 'Mestni trg 14', 'city' => 'Škofja Loka', 'country' => 'SI',
            'latitude' => '46.1655', 'longitude' => '14.3064',
            'access' => "Razkladanje z **dvorišča**\n<script>alert(1)</script> [x](javascript:alert(1))",
        ]);
        self::assertResponseStatusCodeSame(303);
        $venue = $this->em()->getRepository(Venue::class)->findOneBy([]);
        self::assertNotNull($venue);
        self::assertSame('sever', $venue->getCrew()?->getSlug());
        self::assertTrue($venue->isVisibleToEveryone());
        self::assertCount(1, $venue->getSpaces(), 'A venue starts with one space.');
        $path = '/venues/'.$venue->getId();

        $this->get('/spaces/'.$venue->getActiveSpaces()[0]->getId().'/edit');
        self::assertCount(0, $this->client->getCrawler()->filter('[name="space[name]"]'), 'The only space needs no name.');
        $this->submit('space', ['stageWidth' => '10.4', 'stageDepth' => '7.5', 'capacity' => '248', 'rigging' => '14 cugov']);
        self::assertResponseStatusCodeSame(303);

        $this->get($path.'/contacts/new');
        $this->submit('contact', ['name' => 'Marko Izmišljen', 'phone' => '+386 40 000 111', 'role' => 'Hišni tehnik']);
        self::assertResponseStatusCodeSame(303);

        $this->get($path.'/equipment/new');
        $this->submit('equipment_item', ['category' => 'Profilni reflektorji', 'manufacturer' => 'ETC', 'model' => 'Source Four', 'quantity' => '12']);
        self::assertResponseStatusCodeSame(303);

        $this->get($path.'/files/new?kind=plan');
        $this->submit('attachment', ['title' => 'Lučni načrt'], ['files' => [SampleFiles::upload('nacrt.pdf', SampleFiles::pdf())]]);
        self::assertResponseStatusCodeSame(303);

        $this->get($path.'/files/new?kind=photo');
        $this->submit('attachment', [], ['files' => [
            SampleFiles::upload('IMG_1.jpg', SampleFiles::photo()),
            SampleFiles::upload('IMG_2.jpg', SampleFiles::photo()),
        ]]);
        self::assertResponseStatusCodeSame(303);

        $page = $this->get($path);
        self::assertResponseIsSuccessful();
        foreach (['Mestni trg 14', '14 cugov', '248', 'Marko Izmišljen', 'Hišni tehnik', 'ETC Source Four', 'Lučni načrt', 'IMG_1', 'IMG_2'] as $text) {
            self::assertStringContainsString($text, $page->filter('main')->text());
        }
        self::assertCount(2, $page->filter('#photos img'));

        // Remarks are Markdown, and only that.
        self::assertSame('dvorišča', $page->filter('main strong')->first()->text());
        self::assertCount(0, $page->filter('main script, main a[href^="javascript"]'));

        foreach (['skofja', 'marko', 'source four', 'dvorisca', '14 cugov'] as $query) {
            self::assertGreaterThan(0, $this->get('/search?q='.rawurlencode($query))->filter('main .row-title')->count(), $query);
        }
    }

    public function testMistakesAreExplainedAndNothingIsSaved(): void
    {
        $this->signIn($this->user('nina', ['sever' => CrewRole::Editor]));

        $this->get('/venues/new');
        $page = $this->submit('venue', ['name' => '', 'latitude' => '146', 'website' => 'javascript:alert(1)']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(4, $page->filter('form[name="venue"] .form-error'), 'Name, latitude, website, and the missing longitude.');
        self::assertSame(0, $this->em()->getRepository(Venue::class)->count());
    }

    public function testAFormWithoutItsTokenIsRefused(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true);
        $this->signIn($editor);
        $before = $this->fingerprint();

        $this->client->request('POST', '/venues/new', ['venue' => ['name' => 'Ponaredek']]);
        self::assertResponseStatusCodeSame(422);
        foreach (['/venues/'.$venue->getId().'/still-current', '/records/venue/'.$venue->getId().'/archive'] as $path) {
            $this->client->request('POST', $path);
            // Symfony sends whoever has no valid token to sign in again.
            self::assertResponseRedirects('http://localhost/login', 302, $path);
        }
        self::assertSame($before, $this->fingerprint());
    }

    public function testArchivingHidesAndRestoringBringsBack(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true, 'Stara dvorana');
        $this->signIn($editor);
        $token = $this->actionToken($venue);

        $this->client->request('POST', '/records/venue/'.$venue->getId().'/archive', ['_token' => $token]);
        self::assertStringNotContainsString('Stara dvorana', $this->get('/')->filter('main')->text());
        self::assertCount(0, $this->get('/search?q=stara')->filter('main .row-title'));
        self::assertStringContainsString('Stara dvorana', $this->get('/?archived=1')->filter('main')->text());
        $this->get('/venues/'.$venue->getId().'/files/new');
        self::assertResponseStatusCodeSame(403, 'Nothing is added to an archived venue.');

        $this->client->request('POST', '/records/venue/'.$venue->getId().'/restore', ['_token' => $token]);
        self::assertStringContainsString('Stara dvorana', $this->get('/')->filter('main')->text());
    }

    public function testTheOnlySpaceStays(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true);
        $this->signIn($editor);

        $this->client->request('POST', '/records/space/'.$venue->getActiveSpaces()[0]->getId().'/archive', ['_token' => $this->actionToken($venue)]);

        self::assertCount(1, $this->again($venue)->getActiveSpaces());
    }

    public function testSpacesShowOnceThereIsMoreThanOne(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true);
        $this->signIn($editor);
        $before = $this->get('/venues/'.$venue->getId())->filter('main')->text();
        self::assertStringNotContainsString('Velika dvorana', $before);

        $this->get('/venues/'.$venue->getId().'/spaces/new');
        $this->submit('space', ['name' => 'Mali oder']);
        self::assertResponseStatusCodeSame(303);

        $after = $this->get('/venues/'.$venue->getId())->filter('main')->text();
        self::assertStringContainsString('Velika dvorana', $after);
        self::assertStringContainsString('Mali oder', $after);
    }
}
