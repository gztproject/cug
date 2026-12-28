<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use App\Tests\Support\FakeGeocoder;

final class MapTest extends AppTestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        FakeGeocoder::reset();
        $this->user = $this->user('nina', ['sever' => CrewRole::Editor]);
    }

    public function testTheMapHoldsWhatTheUserSees(): void
    {
        $here = $this->at($this->venue($this->user, 'sever', true, 'Dom Primer'), 46.05, 14.5);
        $this->at($this->venue($this->user, 'sever', false, 'Klub Izmislek'), 46.1, 14.5);
        $this->at($this->venue($this->user, 'sever', true, 'Daljni oder'), 48.2, 16.3);
        $this->at($this->venue($this->user, 'jug', false, 'Tuja skrivnost'), 46.06, 14.5);
        $this->venue($this->user, 'sever', true, 'Brez lokacije');
        $this->signIn($this->user);

        $page = $this->get('/venues/map');
        self::assertSame(['Daljni oder', 'Dom Primer', 'Klub Izmislek'], $page->filter('[data-nearby-target="place"] .row-title')->each(static fn ($title): string => $title->text()));
        self::assertSelectorTextContains('main', '1 prizorišče še nima lokacije');

        $page = $this->get('/venues/'.$here->getId());
        self::assertSame(['Klub Izmislek'], $page->filter('#location .row-title')->each(static fn ($title): string => $title->text()));
        self::assertSelectorTextContains('#location', '5,6 km');
        self::assertStringNotContainsString('Tuja skrivnost', $page->html());
    }

    public function testAnAddressIsLookedUp(): void
    {
        FakeGeocoder::$known['Izmišljena ulica 1, 4000 Kranj'] = ['lat' => '46.2391', 'lon' => '14.3556', 'place_rank' => 30, 'display_name' => 'Izmišljena ulica 1, Kranj'];
        $this->signIn($this->user);
        $this->locate(['address' => 'Izmišljena ulica 1', 'postalCode' => '4000', 'city' => 'Kranj', 'country' => 'SI']);

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"found": {"latitude": 46.2391, "longitude": 14.3556, "label": "Izmišljena ulica 1, Kranj", "exact": true}}', (string) $this->client->getResponse()->getContent());

        FakeGeocoder::$refusal = 503;
        $this->locate(['address' => 'Druga ulica 2']);
        self::assertResponseStatusCodeSame(502);
    }

    public function testNobodySearchesWithoutEnd(): void
    {
        $this->signIn($this->user);
        $token = $this->tokenForLookups();
        for ($i = 0; $i < 60; ++$i) {
            $this->client->request('POST', '/venues/locate', ['_token' => $token]);
        }
        self::assertResponseIsSuccessful();
        $this->client->request('POST', '/venues/locate', ['_token' => $token]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testMapsCanBeTurnedOff(): void
    {
        $venue = $this->at($this->venue($this->user, 'sever', true), 46.05, 14.5);
        $this->signIn($this->user);
        $this->get('/venues/'.$venue->getId());
        self::assertStringContainsString("img-src 'self' data: https://tile.openstreetmap.org;", $this->client->getResponse()->headers->get('Content-Security-Policy').';');

        $this->restartWith(['MAPS_ENABLED' => 'false']);
        $this->signIn($this->again($this->user));
        foreach (['/venues/map', '/venues/new', '/venues/'.$venue->getId()] as $path) {
            $page = $this->get($path);
            self::assertResponseIsSuccessful($path);
            self::assertStringNotContainsString('tile.openstreetmap.org', $page->html().$this->client->getResponse()->headers->get('Content-Security-Policy'));
        }
        $this->client->request('POST', '/venues/locate', ['_token' => $this->actionToken($this->again($venue)), 'city' => 'Kranj']);
        self::assertResponseStatusCodeSame(404);
        self::assertSame([], FakeGeocoder::$asked);
    }

    public function testAnotherMapServer(): void
    {
        $this->restartWith(['MAP_TILE_URL' => 'https://{s}.tiles.example.org:8443/{z}/{x}/{y}.png']);
        $this->get('/login');
        self::assertStringContainsString('https://*.tiles.example.org:8443', (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));
    }

    /** @param array<string, string> $fields */
    private function locate(array $fields): void
    {
        $this->client->request('POST', '/venues/locate', ['_token' => $this->tokenForLookups(), ...$fields]);
    }

    private function tokenForLookups(): string
    {
        return (string) $this->get('/venues/new')->filter('form[name="venue"]')->attr('data-location-token-value');
    }

    /** assets/controllers/directions_controller.js turns it into one for the phone's own app. */
    public function testDirectionsLeadToTheVenueAlsoWithoutJavaScript(): void
    {
        $venue = $this->at($this->venue($this->user, 'sever', true, 'Dvorana "Pod (odrom)"'), 46.05, 14.5);
        $performance = $this->performance($this->show($this->user, 'sever', false), $venue, new \DateTimeImmutable('+3 days')->format('Y-m-d'));
        $this->signIn($this->user);

        foreach (['/', '/venues/'.$venue->getId(), '/performances/'.$performance->getId()] as $path) {
            $link = $this->get($path)->filter('a[data-controller="directions"]');
            self::assertSame('https://www.openstreetmap.org/directions?to=46.05%2C14.5', $link->attr('href'), $path);
            self::assertSame(['46.05', '14.5', 'Dvorana "Pod (odrom)"'], [$link->attr('data-directions-latitude-value'), $link->attr('data-directions-longitude-value'), $link->attr('data-directions-name-value')]);
        }
    }
}
