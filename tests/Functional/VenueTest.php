<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\EquipmentItem;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Enum\EquipmentCondition;
use App\Tests\Support\SampleFiles;
use Symfony\Component\DomCrawler\Crawler;

/** The everyday work, through the real forms. */
final class VenueTest extends AppTestCase
{
    public function testAVenueIsFilledInAndFound(): void
    {
        $this->signIn($this->user('nina', ['sever' => CrewRole::Editor]));

        $this->get('/venues/new');
        $this->submit('venue', [
            'name' => 'Gledališče Škofja Loka', 'address' => 'Mestni trg 14', 'postalCode' => '4220', 'city' => 'Škofja Loka', 'country' => 'SI',
            'latitude' => '46.1655', 'longitude' => '14.3064',
            'access' => "Razkladanje z **dvorišča**\n<script>alert(1)</script> [x](javascript:alert(1))",
        ]);
        self::assertResponseStatusCodeSame(303);
        $venue = $this->em()->getRepository(Venue::class)->findOneBy([]);
        self::assertNotNull($venue);
        self::assertSame('sever', $venue->getCrew()?->getSlug());
        self::assertTrue($venue->isVisibleToEveryone());
        self::assertCount(1, $venue->getSpaces(), 'A venue starts with one space.');
        self::assertNotNull($venue->getLastCheckedAt(), 'Whoever writes it down has just confirmed it.');
        $path = '/venues/'.$venue->getId();

        $this->get('/spaces/'.$venue->getActiveSpaces()[0]->getId().'/edit');
        self::assertCount(0, $this->client->getCrawler()->filter('[name="space[name]"]'), 'The only space needs no name.');
        $this->submit('space', ['stageWidth' => '10.4', 'stageDepth' => '7.5', 'capacity' => '248', 'rigging' => '14 cugov']);
        self::assertResponseStatusCodeSame(303);

        $this->get($path.'/contacts/new');
        $this->submit('contact', ['name' => 'Marko Izmišljen', 'phone' => '+386 40 000 111', 'role' => 'Hišni tehnik']);
        self::assertResponseStatusCodeSame(303);

        $this->get($path.'/equipment/new');
        $this->submit('equipment_item', ['kind' => 'light_fixture', 'category' => 'Profilni reflektorji', 'manufacturer' => 'ETC', 'model' => 'Source Four', 'quantity' => '12']);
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
        foreach (['Mestni trg 14, 4220 Škofja Loka, Slovenija', '14 cugov', '248', 'Marko Izmišljen', 'Hišni tehnik', 'ETC Source Four', 'Lučni načrt', 'IMG_1', 'IMG_2'] as $text) {
            self::assertStringContainsString($text, $page->filter('main')->text());
        }
        self::assertCount(2, $page->filter('#photos .photos img'));

        // Remarks are Markdown, and only that.
        self::assertSame('dvorišča', $page->filter('main strong')->first()->text());
        self::assertCount(0, $page->filter('main script, main a[href^="javascript"]'));

        foreach (['skofja', 'marko', 'source four', 'dvorisca', '14 cugov'] as $query) {
            self::assertGreaterThan(0, $this->get('/search?q='.rawurlencode($query))->filter('main .row-title')->count(), $query);
        }
    }

    /** The list as a whole is long, and what somebody is after is often one part of it. */
    public function testPartsOfTheList(): void
    {
        $nina = $this->user('nina', ['sever' => CrewRole::Editor]);
        $tine = $this->user('tine', ['jug' => CrewRole::Editor]);
        $ours = $this->venue($nina, 'sever', true, 'Naša dvorana');
        $ours->markChecked(new \DateTimeImmutable('-1 month'), $nina);
        $theirs = $this->venue($tine, 'jug', true, 'Tuja dvorana');
        $theirs->markChecked($long = new \DateTimeImmutable('-7 months'), $tine);
        $this->venue($nina, null, false, 'Moja klet');
        $this->venue($nina, 'sever', true, 'Stara dvorana')->archive(new \DateTimeImmutable());
        // That another crew has a patch somewhere is its own business.
        $this->patch($ours, $tine, 'jug', false);
        $this->patch($theirs, $tine, 'jug', true);
        $this->em()->flush();
        $names = fn (string $query): array => $this->get('/venues'.$query)->filter('.rows .row-title')->each(static fn (Crawler $one): string => $one->text());

        $this->signIn($nina);
        self::assertSame(['Moja klet', 'Naša dvorana', 'Tuja dvorana'], $names(''));
        self::assertSame(['Vsa', 'Naša', 'Dolgo nepreverjena', 'S patchem'], $this->client->getCrawler()->filter('.list-filter a')->each(static fn (Crawler $one): string => $one->text()));
        self::assertSame('Vsa', $this->client->getCrawler()->filter('.list-filter [aria-current]')->text());
        self::assertSame(['Moja klet', 'Naša dvorana'], $names('?only=ours'));
        self::assertSame('Naša', $this->client->getCrawler()->filter('.list-filter [aria-current]')->text());
        self::assertSame(['Moja klet', 'Tuja dvorana'], $names('?only=due'));
        self::assertSame(['še nikoli preverjeno', 'preverjeno '.$long->format('j. n. Y')], $this->client->getCrawler()->filter('.row-checked')->each(static fn (Crawler $one): string => $one->text()));
        self::assertSame(['Tuja dvorana'], $names('?only=patch'));
        self::assertSame(['Moja klet', 'Naša dvorana', 'Tuja dvorana'], $names('?only=everything'), 'Anything else is the whole list.');
        self::assertSame(['Stara dvorana'], $names('?archived=1&only=patch'));
        self::assertCount(0, $this->client->getCrawler()->filter('.list-filter'), 'The archive has no parts.');

        $this->signIn($tine);
        self::assertSame(['Tuja dvorana'], $names('?only=ours'));
        self::assertSame(['Naša dvorana', 'Tuja dvorana'], $names('?only=patch'));
        $this->again($theirs)->archive(new \DateTimeImmutable());
        $this->em()->flush();
        self::assertSame([], $names('?only=ours'));
        self::assertSame('V tem izboru ni nobenega prizorišča.', $this->client->getCrawler()->filter('main .empty')->text());
        self::assertCount(4, $this->client->getCrawler()->filter('.list-filter a'), 'And the way back to the others stays.');
    }

    public function testEquipmentStandsInATree(): void
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($editor, 'sever', true);
        $this->equipment($venue, 'Stara luč')->setKind(null);
        $this->equipment($venue);
        $this->em()->flush();
        $this->signIn($editor);

        $page = $this->get('/venues/'.$venue->getId().'/equipment/new');
        self::assertSame(['Zvok', 'Luč', 'Video', 'Drugo'], $page->filter('select[name="equipment_item[kind]"] optgroup')->each(static fn (Crawler $group): string => (string) $group->attr('label')));
        $page = $this->submit('equipment_item', ['model' => 'SM58', 'quantity' => '4']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('Izberi kategorijo.', $page->filter('.form-error')->text());
        self::assertSame(2, $this->rows('equipment_item'));

        // The free text may stay empty, and the next empty form already has the same kind.
        $form = $page->filter('form[name="equipment_item"]')->form(['equipment_item[kind]' => 'sound_microphone']);
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'save_and_add' => '1']);
        self::assertResponseRedirects('/venues/'.$venue->getId().'/equipment/new?kind=sound_microphone');
        self::assertSame('sound_microphone', $this->client->followRedirect()->filter('select[name="equipment_item[kind]"] option[selected]')->attr('value'));
        self::assertSame(1, $this->rows('equipment_item', "model = 'SM58' AND kind = 'sound_microphone' AND category IS NULL"));

        // In the order of the tree, without its empty parts, and what nobody has sorted comes last.
        $page = $this->get('/venues/'.$venue->getId());
        self::assertSame(
            ['Zvok', 'Mikrofoni', 'SM58', 'Luč', 'Reflektorji in druga svetila', 'ETC Source Four 26°', 'Še nerazvrščeno', 'ETC Stara luč'],
            $page->filter('#equipment h3, #equipment h4, #equipment .row-title')->each(static fn (Crawler $part): string => $part->text()),
        );
        // Folded away, and the line that opens it says what there is.
        self::assertCount(1, $page->filter('#equipment details:not([open]) .equipment .row-title:contains("SM58")'));
        self::assertSame('Zvok (1), Luč (1), Še nerazvrščeno (1)', $page->filter('#equipment summary')->text());
        $this->em()->getRepository(EquipmentItem::class)->findOneBy(['model' => 'SM58'])?->setCondition(EquipmentCondition::Faulty);
        $this->em()->flush();
        self::assertSame('V okvari (1)', $this->get('/venues/'.$venue->getId())->filter('#equipment summary .tag-faulty')->text());

        // What has no category gets one in the list itself, one after another without opening each.
        $pickers = $page->filter('#equipment form[action$="/kind"]');
        self::assertCount(1, $pickers, 'Only where a category is missing.');
        $this->client->submit($pickers->form(['kind' => 'light_dimmer']));
        self::assertResponseRedirects('/venues/'.$venue->getId().'#equipment');
        $page = $this->client->followRedirect();
        self::assertSame(1, $this->rows('equipment_item', "model = 'Stara luč' AND kind = 'light_dimmer'"));
        self::assertCount(0, $page->filter('#equipment form[action$="/kind"]'));
        self::assertStringNotContainsString('Še nerazvrščeno', $page->filter('#equipment')->text());

        // Found by its place in the tree too, although nobody wrote "mikrofoni" anywhere.
        self::assertSame(['SM58'], $this->get('/search?q=mikrofoni')->filter('.equipment .row-title')->each(static fn (Crawler $item): string => $item->text()));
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
        self::assertStringNotContainsString('Stara dvorana', $this->get('/venues')->filter('main')->text());
        self::assertCount(0, $this->get('/search?q=stara')->filter('main .row-title'));
        self::assertStringContainsString('Stara dvorana', $this->get('/venues?archived=1')->filter('main')->text());
        $this->get('/venues/'.$venue->getId().'/files/new');
        self::assertResponseStatusCodeSame(403, 'Nothing is added to an archived venue.');

        $this->client->request('POST', '/records/venue/'.$venue->getId().'/restore', ['_token' => $token]);
        self::assertStringContainsString('Stara dvorana', $this->get('/venues')->filter('main')->text());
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
