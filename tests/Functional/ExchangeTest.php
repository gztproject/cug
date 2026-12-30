<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Installation;
use App\Entity\SeatingPlan;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueLink;
use App\Enum\Confidence;
use App\Enum\CrewRole;
use App\Enum\EquipmentKind;
use App\Enum\LinkKind;
use App\Exchange\ExchangeReader;
use App\Exchange\Problem;
use App\Stage\Bar;
use App\Tests\Support\SampleExchange;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;

/** Venues as files: out of one installation, and into another. */
final class ExchangeTest extends AppTestCase
{
    // Import

    public function testAnImportedVenueHasEverythingFromTheFile(): void
    {
        $user = $this->editor();
        $this->import((string) file_get_contents(__DIR__.'/../../docs/example.cug.json'));

        $venue = $this->only();
        self::assertResponseRedirects('/venues/'.$venue->getId());
        self::assertSame(['Example House of Culture', 'Exampleton', 'SI', 46.123456, 14.654321], [$venue->getName(), $venue->getCity(), $venue->getCountry(), $venue->getLatitude(), $venue->getLongitude()]);
        self::assertSame(['+386 1 000 00 00', 'info@venue.example.org'], [$venue->getPhone(), $venue->getEmail()]);
        self::assertCount(1, $venue->getSpaces());
        self::assertSame(['Main hall', '10.50', 320], [$venue->getActiveSpaces()[0]->getName(), $venue->getActiveSpaces()[0]->getStageWidth(), $venue->getActiveSpaces()[0]->getCapacity()]);
        self::assertSame(1, $this->rows('equipment_item', "model = 'Spot 26°' AND quantity = 12 AND item_condition = 'good' AND space_id IS NOT NULL"));
        // Nobody was there, and a general number isn't a person.
        self::assertNull($venue->getLastCheckedAt());
        self::assertSame(0, $this->rows('contact'));
        self::assertSame($user->getId()->toRfc4122(), $venue->getOwner()->getId()->toRfc4122());
        self::assertSame(['sever', true], [$venue->getCrew()?->getSlug(), $venue->isVisibleToEveryone()]);

        $page = $this->get('/venues/'.$venue->getId());
        self::assertSelectorTextContains('#origins', 'The height is from a photo.');
        self::assertSelectorTextContains('#origins', 'The crew that wrote it down first');
        self::assertSame('https://venue.example.org/plan.pdf', $page->filter('#links a.row-title')->attr('href'));
        self::assertSame('tel:+38610000000', $page->filter('.reach-row a[href^="tel:"]')->attr('href'));
        self::assertSelectorTextContains('.current-check', 'Tega še nihče ni potrdil');
    }

    public function testTheSameFileTwiceMakesNothingTwice(): void
    {
        $this->editor();
        $json = (string) file_get_contents(__DIR__.'/../../docs/example.cug.json');
        $this->import($json);
        $before = $this->fingerprint();

        $page = $this->upload($json);
        self::assertSelectorTextContains('.import-about', 'že uvoženo');
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');
        self::assertCount(0, $page->filter('.changes'));
        $this->send($page);

        self::assertResponseRedirects('/venues');
        self::assertSame($before, $this->fingerprint());
    }

    /** Two windows, or an impatient second click. */
    public function testTheSamePreviewIsSavedOnlyOnce(): void
    {
        $this->editor();
        $form = $this->upload(SampleExchange::json())->filter('#import')->form();
        $this->client->submit($form);
        self::assertSame(1, $this->rows('venue'));

        $this->client->submit($form);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->rows('venue'));
        self::assertSame(0, $this->rows('venue_import'));
    }

    public function testAnUpdateTakesOnlyWhatWasTicked(): void
    {
        $this->editor();
        $record = SampleExchange::venue(['address' => 'Stara 1', 'remarks' => 'Prva', 'spaces' => [SampleExchange::space(['capacity' => 100])], 'equipment' => [SampleExchange::item()]]);
        $this->import(SampleExchange::json([$record]));
        $venue = $this->only();
        $venue->setRemarks("Naša\r\nopomba");
        $this->em()->flush();

        self::assertIsArray($record['spaces']);
        self::assertIsArray($record['spaces'][0]);
        self::assertIsArray($record['equipment']);
        self::assertIsArray($record['equipment'][0]);
        $record = [
            ...$record,
            'address' => 'Nova 2',
            'postal_code' => '1234',
            'website' => 'https://example.org/',
            'remarks' => 'Druga',
            'spaces' => [[...$record['spaces'][0], 'capacity' => 150], SampleExchange::space(['name' => 'Mali oder', 'capacity' => 40])],
            'equipment' => [[...$record['equipment'][0], 'quantity' => 10], SampleExchange::item(['model' => 'Fresnel'])],
        ];
        $page = $this->upload(SampleExchange::json([$record]));

        // Filling a gap is ticked, replacing something isn't, and to begin with nothing happens at all.
        $changes = $page->filter('.changes > li')->each(static fn (Crawler $change): array => [$change->filter('label')->text(), null !== $change->filter('input')->attr('checked')]);
        self::assertContains(['Naslov', false], $changes);
        self::assertContains(['Spletna stran', true], $changes);
        self::assertContains(['Nov prostor', true], $changes);
        self::assertContains(['Poštna številka', true], $changes);
        self::assertCount(8, $changes);
        self::assertStringContainsString("Naša\nopomba", $page->filter('.changes')->text(normalizeWhitespace: false));
        self::assertSame('skip', $page->filter('.import-venue input[type="radio"][checked]')->attr('value'));

        $keys = $page->filter('.changes input')->each(static fn (Crawler $input): string => (string) $input->attr('value'));
        $this->send($page, [1 => 'update:'.$venue->getId()], [1 => array_values(array_filter($keys, static fn (string $key): bool => !\in_array($key, ['remarks', 'address'], true)))]);
        self::assertResponseRedirects('/venues/'.$venue->getId());

        $venue = $this->only();
        self::assertSame(['Stara 1', '1234', 'https://example.org/', "Naša\r\nopomba"], [$venue->getAddress(), $venue->getPostalCode(), $venue->getWebsite(), $venue->getRemarks()]);
        self::assertSame([150, 40], array_map(static fn ($space): ?int => $space->getCapacity(), $venue->getActiveSpaces()));
        self::assertSame(['Source Four 26°:10', 'Fresnel:12'], $this->column("SELECT model || ':' || quantity FROM equipment_item ORDER BY quantity"));

        // The new space is known from now on, so the third time only what was refused is left.
        self::assertCount(2, $this->upload(SampleExchange::json([$record]))->filter('.changes > li'));
    }

    public function testAPlaceInTheTreeIsOfferedWhereThereIsNone(): void
    {
        $this->editor();
        $item = SampleExchange::item();
        $record = SampleExchange::venue(['equipment' => [$item]]);
        $this->import(SampleExchange::json([$record]));
        self::assertSame(1, $this->rows('equipment_item', 'kind IS NULL'), 'A file from before the tree.');

        $record['equipment'] = [[...$item, 'kind' => 'light_fixture']];
        $page = $this->upload(SampleExchange::json([$record]));
        self::assertCount(1, $page->filter('.changes > li input[checked]'));
        self::assertStringContainsString('Kategorija', $page->filter('.changes')->text());
        self::assertStringContainsString('Reflektorji in druga svetila', $page->filter('.changes')->text());
        $this->send($page, [1 => 'update:'.$this->only()->getId()], [1 => [(string) $page->filter('.changes input')->attr('value')]]);
        self::assertSame(1, $this->rows('equipment_item', "kind = 'light_fixture' AND category = 'Profilni reflektorji'"));

        // The other way round, a file that doesn't know it takes nothing away.
        $record['equipment'] = [$item];
        $this->upload(SampleExchange::json([$record]));
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');
    }

    public function testWhatTheFileDoesNotKnowErasesNothing(): void
    {
        $this->editor();
        $id = SampleExchange::id();
        $full = SampleExchange::venue(['id' => $id, 'address' => 'Ulica 1', 'latitude' => 46.05, 'longitude' => 14.5, 'phone' => '01 000', 'links' => [SampleExchange::link()], 'provenance' => ['confidence' => 'low', 'notes' => 'Iz knjige.']]);
        $this->import(SampleExchange::json([$full]));

        $page = $this->upload(SampleExchange::json([['id' => $id, 'name' => 'Novo ime', 'city' => null, 'address' => '', 'latitude' => null, 'phone' => null, 'longitude' => null, 'spaces' => [SampleExchange::space()], 'links' => null]]));
        self::assertSame(['Ime', 'Nov prostor'], $page->filter('.changes label')->each(static fn (Crawler $label): string => $label->text()));
        $venue = $this->only();
        $this->send($page, [1 => 'update:'.$venue->getId()], [1 => ['name']]);

        $venue = $this->only();
        self::assertSame(['Novo ime', 'Izmislek', 'Ulica 1', 46.05, '01 000'], [$venue->getName(), $venue->getCity(), $venue->getAddress(), $venue->getLatitude(), $venue->getPhone()]);
        self::assertCount(1, $venue->getLinks());
        $origin = $venue->getOrigins()[0];
        self::assertSame([Confidence::Low, 'Iz knjige.'], [$origin?->getConfidence(), $origin?->getNotes()]);
    }

    public function testAVenueWrittenDownByHandCanBeLinked(): void
    {
        $user = $this->editor();
        $venue = $this->venue($user, 'sever', false, 'Kulturni dom Izmislek')->setCity('Izmislek')->setAddress('Prava 5');
        $this->em()->flush();
        $json = SampleExchange::json([SampleExchange::venue(['address' => 'Napačna 6', 'provenance' => ['confidence' => 'low']])]);

        $page = $this->upload($json);
        self::assertSelectorTextContains('.import-about', 'morda že obstaja');
        self::assertSelectorTextContains('.import-candidate', 'Kulturni dom Izmislek');
        self::assertSame('skip', $page->filter('.import-venue input[type="radio"][checked]')->attr('value'));
        $this->send($page, [1 => 'link:'.$venue->getId()]);

        // Nothing was taken from there, so its doubts aren't ours.
        $venue = $this->only();
        self::assertSame(['Kulturni dom Izmislek', 'Prava 5', false], [$venue->getName(), $venue->getAddress(), $venue->isVisibleToEveryone()]);
        self::assertFalse($venue->isUncertain());
        self::assertSelectorTextContains('.import-about', 'že uvoženo', (string) $this->upload($json)->filter('.import-about')->text());
    }

    public function testUncertainFactsAreMarkedUntilSomebodyConfirmsThem(): void
    {
        $this->editor();
        $page = $this->upload(SampleExchange::json([SampleExchange::venue(['provenance' => ['confidence' => 'low']])]));
        self::assertSelectorTextContains('.import-about .tag-uncertain', 'nezanesljivi podatki');
        $this->send($page);
        $venue = $this->only();

        $this->get('/venues');
        self::assertSelectorTextContains('.rows .tag-uncertain', 'nezanesljivi podatki');
        $page = $this->get('/venues/'.$venue->getId());
        self::assertSelectorTextContains('.current-check .tag-uncertain', 'nezanesljivi podatki');

        $this->client->submit($page->filter('form[action$="/still-current"]')->form());
        self::assertCount(0, $this->get('/venues')->filter('.tag-uncertain'));
        $this->get('/venues/'.$venue->getId());
        self::assertSelectorNotExists('.current-check .tag-uncertain');
        self::assertSelectorTextContains('#origins', 'nezanesljivo');
    }

    public function testTheOtherVenuesInAFileWithMistakesCanBeImported(): void
    {
        $this->editor();
        $page = $this->upload(SampleExchange::json([
            SampleExchange::venue(['name' => 'Slaba', 'email' => 'ni naslov', 'country' => 'XX']),
            SampleExchange::venue(['name' => 'Tudi slaba', 'spaces' => [SampleExchange::space(['capacity' => 'veliko'])]]),
            SampleExchange::venue(['name' => 'Dobra', 'city' => 'Drugje']),
        ]));
        $problems = $page->filter('.import-problems')->each(static fn (Crawler $list): string => $list->text());
        self::assertStringContainsString('Splošna e-pošta:', $problems[0]);
        self::assertStringContainsString('Država:', $problems[0]);
        self::assertSame('Sedeži (1. po vrsti): ni celo število.', $problems[1]);

        // A forged choice for the first one takes nothing with it.
        $values = $page->filter('#import')->form()->getPhpValues();
        self::assertIsArray($values['decisions']);
        $this->client->request('POST', $page->filter('#import')->form()->getUri(), [...$values, 'decisions' => [1 => ['choice' => 'create', 'seen' => ''], ...\array_slice($values['decisions'], 0)]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->rows('venue'));

        $this->send($page);
        self::assertSame(['Dobra'], $this->column('SELECT name FROM venue'));
    }

    #[TestWith(['{', 'poškodovana'])]
    #[TestWith(['{"format":"cug-exchange","version":7}', 'novejšega CUG-a (oblika 7)'])]
    public function testAUselessFileIsExplained(string $content, string $explanation): void
    {
        $this->editor();
        $this->get('/venues/import');
        $this->submit('import_file', [], ['file' => SampleExchange::upload($content)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', $explanation);
        self::assertSame(0, $this->rows('venue_import'));
    }

    public function testNothingInAFileBecomesPartOfThePage(): void
    {
        $this->editor();
        $evil = '<script>alert(1)</script><img src=x onerror=alert(1)>';
        $page = $this->upload(SampleExchange::json([SampleExchange::venue([
            'name' => $evil,
            'address' => $evil,
            'phone' => '" onclick="alert(1)',
            'remarks' => $evil.' [klik](javascript:alert(1)) ![](https://example.org/pika.gif)',
            'spaces' => [SampleExchange::space(['name' => $evil]), SampleExchange::space(['name' => $evil.'2'])],
            'equipment' => [SampleExchange::item(['model' => $evil])],
            'links' => [SampleExchange::link(['title' => $evil, 'format' => '<b>'])],
            'provenance' => ['notes' => $evil],
        ])], ['source' => ['id' => SampleExchange::SOURCE, 'name' => $evil]]));
        $harmless = static function (Crawler $page): void {
            self::assertCount(0, $page->filter('main script, main img, main b, main [onclick], main [onerror], main a[href^="javascript"]'));
        };
        $harmless($page);
        $this->send($page);

        $venue = $this->only();
        foreach (['/', '/venues', '/venues/'.$venue->getId(), '/venues/export', '/venues/'.$venue->getId().'/edit'] as $path) {
            $harmless($this->get($path));
            self::assertResponseIsSuccessful();
        }
    }

    public function testTheLogSaysWhoImportedWhatButNoNumbers(): void
    {
        $this->editor();
        $this->import(SampleExchange::json([SampleExchange::venue(['phone' => '01 234 56 78', 'email' => 'info@example.org', 'provenance' => ['notes' => 'Skrivnost']])]));

        self::assertSame(1, $this->rows('activity_entry', "action = 'imported' AND subject_type = 'VenueOrigin' AND subject_label = 'Dom kulture Izmislek' AND actor_id IS NOT NULL"));
        self::assertSame(0, $this->rows('activity_entry', "t::text ~ '01 234|info@|Skrivnost'"));
    }

    // Rights

    public function testAViewerImportsOnlyForThemselves(): void
    {
        $this->signIn($this->user('vida', ['sever' => CrewRole::Viewer]));
        $page = $this->upload(SampleExchange::json());
        self::assertCount(0, $page->filter('[name="import_keeper[scope][everyone]"]'));

        $form = $page->filter('#import')->form();
        $forged = $form->getPhpValues();
        $forged['import_keeper'] = ['scope' => ['keeper' => $this->crew('sever')->getId()->toRfc4122(), 'everyone' => '1'], '_token' => $page->filter('[name="import_keeper[_token]"]')->attr('value')];
        $this->client->request('POST', $form->getUri(), $forged);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->rows('venue'));

        $this->send($page);
        self::assertSame(['owner'], $this->column('SELECT visibility FROM venue'));
    }

    public function testTheKeeperIsChosenOnceForAll(): void
    {
        $this->editor();
        $page = $this->upload(SampleExchange::json([SampleExchange::venue(['name' => 'Ena']), SampleExchange::venue(['name' => 'Dve'])]));
        $form = $page->filter('#import')->form();
        unset($form['import_keeper[scope][everyone]']);
        $this->client->submit($form, ['import_keeper[scope][keeper]' => $this->crew('sever')->getId()->toRfc4122()]);

        self::assertResponseRedirects('/venues');
        self::assertSame(['crew', 'crew'], $this->column('SELECT visibility FROM venue'));
    }

    /** The same name, the same place, and even the same record: somebody else's private venue doesn't show. */
    public function testNobodyLearnsThatAPrivateVenueExists(): void
    {
        $record = SampleExchange::venue(['name' => 'Skrivna dvorana', 'latitude' => 46.05, 'longitude' => 14.5]);
        $this->editor();
        $page = $this->upload(SampleExchange::json([$record]));
        $form = $page->filter('#import')->form();
        unset($form['import_keeper[scope][everyone]']);
        $this->client->submit($form);
        $hidden = $this->only();
        self::assertFalse($hidden->isVisibleToEveryone());

        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));
        $page = $this->upload(SampleExchange::json([$record]));
        self::assertSelectorTextContains('.import-about', 'novo');
        self::assertCount(0, $page->filter('.import-candidate'));
        self::assertStringNotContainsString($hidden->getId()->toRfc4122(), (string) $this->client->getResponse()->getContent());

        // Guessing its number is answered like any number that doesn't exist.
        foreach ([$hidden->getId()->toRfc4122(), SampleExchange::id()] as $id) {
            $this->send($page, [1 => 'update:'.$id], [1 => ['name']]);
            self::assertResponseStatusCodeSame(422);
            $answers[] = $this->client->getCrawler()->filter('.form-error')->each(static fn (Crawler $error): string => $error->text());
        }
        self::assertSame($answers[0], $answers[1]);

        $this->send($page);
        self::assertSame(2, $this->rows('venue', "name = 'Skrivna dvorana'"));
    }

    public function testAVenueOfAnotherCrewIsShownButNotChanged(): void
    {
        $owner = $this->user('eva', ['sever' => CrewRole::Editor]);
        $venue = $this->venue($owner, 'sever', true, 'Dom kulture Izmislek')->setCity('Izmislek');
        $this->em()->flush();
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        $page = $this->upload(SampleExchange::json([SampleExchange::venue(['address' => 'Podtaknjena 1'])]));
        self::assertSelectorTextContains('.import-candidate', 'ne moreš spreminjati');
        self::assertSame(['create', 'skip'], $page->filter('.import-venue input[type="radio"]')->extract(['value']));
        foreach (['update', 'link'] as $action) {
            $this->send($page, [1 => $action.':'.$venue->getId()], [1 => ['address']]);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertNull($this->again($venue)->getAddress());
        self::assertSame(0, $this->rows('venue_origin'));
    }

    public function testAnotherUsersUploadIsNotFound(): void
    {
        $this->editor();
        $this->upload(SampleExchange::json());
        $path = $this->client->getRequest()->getPathInfo();
        $this->signIn($this->user('tine', ['sever' => CrewRole::Editor]));
        $this->get($path);

        self::assertResponseStatusCodeSame(404);
    }

    public function testWithoutATokenNothingIsSaved(): void
    {
        $this->editor();
        $page = $this->upload(SampleExchange::json());
        $values = $page->filter('#import')->form()->getPhpValues();
        self::assertIsArray($values['import_keeper']);
        unset($values['import_keeper']['_token']);
        $this->client->request('POST', $this->client->getRequest()->getPathInfo(), $values);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', '/venues/export', ['venues' => ['x']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->rows('venue'));
    }

    // Conflicts

    public function testWhatChangedSinceThePreviewIsShownAgain(): void
    {
        $this->editor();
        $record = SampleExchange::venue(['address' => 'Stara 1']);
        $this->import(SampleExchange::json([$record]));
        $page = $this->upload(SampleExchange::json([[...$record, 'address' => 'Nova 2'], SampleExchange::venue(['name' => 'Čisto druga', 'city' => 'Drugje'])]));
        $venue = $this->only();
        $venue->setAddress('Medtem popravljena 3');
        $this->em()->flush();

        $this->send($page, [1 => 'update:'.$venue->getId()], [1 => ['address']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.changes', 'Medtem popravljena 3');
        self::assertSame(1, $this->rows('venue'), 'All of it or nothing.');

        $this->send($this->client->getCrawler(), [1 => 'update:'.$venue->getId()], [1 => ['address']]);
        self::assertResponseRedirects('/venues');
        self::assertSame(['Nova 2'], $this->column("SELECT address FROM venue WHERE name = 'Dom kulture Izmislek'"));
        self::assertSame(2, $this->rows('venue'));
    }

    public function testSomebodyElseWasFaster(): void
    {
        $json = SampleExchange::json();
        $tine = $this->user('tine', ['sever' => CrewRole::Editor]);
        $this->editor();
        $page = $this->upload($json);
        $command = $this->command();
        self::assertSame(0, $command->execute(['file' => $this->path($json), '--user' => $tine->getEmail(), '--crew' => 'sever', '--everyone' => true]), $command->getDisplay());

        $this->send($page);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.import-about', 'že uvoženo');
        self::assertSame(1, $this->rows('venue'));
    }

    public function testTwoRecordsCannotBecomeTheSameVenue(): void
    {
        $user = $this->editor();
        $venue = $this->venue($user, 'sever', true, 'Dom kulture')->setCity('Izmislek');
        $this->em()->flush();
        $page = $this->upload(SampleExchange::json([SampleExchange::venue(), SampleExchange::venue(['name' => 'Kulturni dom'])]));
        $this->send($page, [1 => 'link:'.$venue->getId(), 2 => 'link:'.$venue->getId()]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->rows('venue_origin'));
    }

    public function testAFormThatWasCutOffSavesNothing(): void
    {
        $this->editor();
        $values = $this->upload(SampleExchange::json())->filter('#import')->form()->getPhpValues();
        unset($values['complete']);
        $this->client->request('POST', $this->client->getRequest()->getPathInfo(), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'niso prispele');
        self::assertSame(0, $this->rows('venue'));
    }

    public function testWhatWasPutAwayHereStaysAway(): void
    {
        $this->editor();
        $json = SampleExchange::json([SampleExchange::venue(['equipment' => [SampleExchange::item()], 'spaces' => [SampleExchange::space(['name' => 'Velika']), SampleExchange::space(['name' => 'Mala'])]])]);
        $this->import($json);
        $this->db()->executeStatement('UPDATE equipment_item SET archived_at = now()');
        $this->db()->executeStatement("UPDATE space SET archived_at = now() WHERE name = 'Mala'");

        $this->upload($json);
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');
    }

    // Seating

    public function testSeatingPlansComeAlong(): void
    {
        $this->editor();
        $ids = [SampleExchange::id(), SampleExchange::id(), SampleExchange::id(), SampleExchange::id(), SampleExchange::id()];
        $file = static fn (string $rows): string => SampleExchange::json([SampleExchange::venue(['id' => $ids[0], 'spaces' => [
            SampleExchange::space(['id' => $ids[1], 'name' => 'Velika dvorana', 'seating' => [SampleExchange::seating(['id' => $ids[2], 'sections' => [['name' => 'Parter', 'rows' => $rows]]])]]),
            SampleExchange::space(['id' => $ids[3], 'name' => 'Mala dvorana', 'seating' => [SampleExchange::seating(['id' => $ids[4], 'name' => 'Tribuna'])]]),
        ]])]);
        $this->import($file('1-3: 1-12'));
        self::assertSame(['Mala dvorana/Tribuna', 'Velika dvorana/Običajna'], $this->column("SELECT s.name || '/' || p.name FROM seating_plan p JOIN space s ON s.id = p.space_id ORDER BY 1"));

        // Again, and nothing is new. With other rows, all of them are offered as one change.
        $this->upload($file('1-3: 1-12'));
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');
        $page = $this->upload($file('1-2: 1-6'));
        self::assertStringContainsString('1-2: 1-6', $page->filter('.import-candidate')->text());
        self::assertCount(1, $page->filter('.import-candidate input[name*="keys"]'));
    }

    public function testAPlanOfTheSameNameIsTheSamePlan(): void
    {
        $user = $this->editor();
        $venue = $this->venue($user, 'sever', true, 'Dom kulture Izmislek')->setCity('Izmislek');
        $this->plan($venue, [['name' => 'Parter', 'rows' => '1: 1-6']]);
        $archived = $this->plan($venue, [['name' => 'Parter', 'rows' => '1: 1-2']], 'Stara');
        $archived->archive(new \DateTimeImmutable());
        $this->em()->flush();

        $page = $this->upload(SampleExchange::json([SampleExchange::venue(['spaces' => [SampleExchange::space(['seating' => [SampleExchange::seating()]])]])]));
        self::assertStringNotContainsString('Nov sedežni red', $page->filter('.import-candidate')->text());
        self::assertStringContainsString('1: 1-6', $page->filter('.import-candidate')->text(), 'What is here now.');
        self::assertStringNotContainsString('Stara', $page->filter('.import-candidate')->text());
    }

    /** @param array<string, mixed> $section */
    #[TestWith([['rows' => '1: 1-6 1'], 'dvakrat'])]
    #[TestWith([['rows' => 'brez dvopičja'], 'nekaj manjka'])]
    #[TestWith([['rows' => '1: 1-6', 'accessible' => '2: 1'], 'ni'])]
    #[TestWith([['rows' => ''], 'manjka'])]
    #[TestWith([['rows' => '1: 1-6', 'name' => ''], 'manjka'])]
    public function testRowsThatCannotBeReadAreExplained(array $section, string $explanation): void
    {
        $this->editor();
        $page = $this->upload(SampleExchange::json([SampleExchange::venue(['spaces' => [SampleExchange::space(['seating' => [SampleExchange::seating(['sections' => [['name' => 'Parter', ...$section]]])]])]])]));
        self::assertStringContainsString($explanation, $page->filter('.import-problems')->text());
        self::assertSame(0, $this->rows('venue'));
    }

    /** A few characters stand for thousands of seats, so a small file could keep the server busy for hours. */
    public function testAFileFullOfSeatsIsStoppedEarly(): void
    {
        $section = ['name' => 'Parter', 'rows' => '1-100: 1-100'];
        $plans = array_map(static fn (int $number): array => SampleExchange::seating(['name' => 'Red '.$number, 'sections' => array_map(static fn (int $part): array => [...$section, 'name' => 'Del '.$part], range(1, 60))]), range(1, 100));
        $started = microtime(true);
        $file = new ExchangeReader()->read(SampleExchange::json([SampleExchange::venue(['spaces' => [SampleExchange::space(['seating' => $plans])]])]));
        self::assertLessThan(5, microtime(true) - $started);
        self::assertContains('too_many_seats', array_map(static fn (Problem $problem): string => str_replace('import.problem.', '', $problem->message), $file->venues[0]->problems));
    }

    // Export

    public function testAnExportSaysOnlyWhatTheVenueIs(): void
    {
        $user = $this->editor();
        $venue = $this->filled($user, 'sever', true);
        $this->contact($user, 'sever', true, $venue, 'Tajna Oseba');
        $this->performance($this->show($user, 'sever', true, 'Tajna predstava'), $venue, problems: 'Tajna napaka');
        $this->attachment($venue, $user, 'sever', true, 'Tajna datoteka');
        $this->patch($venue, $user, 'sever', true, 'Tajni patch');

        $json = $this->export([$venue]);

        self::assertStringNotContainsStringIgnoringCase('tajn', $json);
        foreach (['Eva', 'eva@example.org', 'Ekipa', 'sever', '+386 40', 'visibility', 'owner', 'crew'] as $secret) {
            self::assertStringNotContainsString($secret, $json);
        }
        $schema = json_decode((string) file_get_contents(__DIR__.'/../../docs/cug-exchange-1.schema.json'), flags: \JSON_THROW_ON_ERROR);
        \assert(\is_object($schema));
        $result = new Validator()->validate(json_decode($json, flags: \JSON_THROW_ON_ERROR), $schema);
        self::assertTrue($result->isValid(), (string) $result->error());
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('gledalisce-primer.cug.json', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testAPrivateVenueTakesASecondYesAndTheRightToSeeIt(): void
    {
        $user = $this->editor();
        $private = $this->venue($user, 'sever', false, 'Zasebna');
        $this->venue($user, 'sever', true, 'Skupna');
        $foreign = $this->venue($this->user('tine', ['jug' => CrewRole::Editor]), 'jug', false, 'Tuja');

        $page = $this->get('/venues/export?all=1');
        self::assertStringNotContainsString('Tuja', $page->filter('main')->text());
        self::assertStringNotContainsString('Zasebna', $page->filter('input[checked]')->closest('fieldset')?->text() ?? '');
        self::assertCount(1, $page->filter('input[checked]'));

        $token = $page->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', '/venues/export', ['_token' => $token, 'venues' => [$private->getId()->toRfc4122()]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'potrdi');

        self::assertStringContainsString('Zasebna', $this->export([$private], ['with_private' => '1']));
        $this->client->request('POST', '/venues/export', ['_token' => $token, 'venues' => [$foreign->getId()->toRfc4122()], 'with_private' => '1']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'vsaj eno');
        $this->get('/venues/export?venue='.$foreign->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testOutAndInAgainIsTheSame(): void
    {
        $user = $this->editor();
        $first = $this->export([$this->filled($user, 'sever', true)]);

        // The same installation recognises its own.
        $this->upload($first);
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');

        $this->elsewhere();
        $this->import($first);
        $second = $this->export([$this->only()]);

        self::assertSame($this->withoutIds($first), $this->withoutIds($second));
        self::assertStringContainsString('Po načrtu.', $second);
        self::assertSame([98, 2, 1], [($layout = $this->seating()->getLayout())->count(), $layout->countAccessible(), $layout->countRestricted()]);
        self::assertSame(1, $this->rows('equipment_item', "model = 'SM58' AND kind = 'sound_microphone' AND category IS NULL"));
        self::assertSame(
            [['Most', 'bridge', -3000, null, null], ['Cug 1', 'fly_bar', 1500, null, 6250], ['Stolp levo', 'boom', 2000, -6500, 3000]],
            array_map(static fn (Bar $bar): array => [$bar->name, $bar->kind->value, $bar->distance, $bar->offset, $bar->height], $this->only()->getActiveSpaces()[0]->getBars()),
        );
    }

    public function testTheBarsOfASpaceAreTakenAsAWhole(): void
    {
        $this->editor();
        $ids = [SampleExchange::id(), SampleExchange::id()];
        $file = static fn (array $bars): string => SampleExchange::json([SampleExchange::venue(['id' => $ids[0], 'spaces' => [SampleExchange::space(['id' => $ids[1], 'bars' => $bars])]])]);
        $cug = ['name' => 'Cug 1', 'kind' => 'fly_bar', 'distance' => 1.5, 'length' => 12, 'height' => 6.25, 'load' => 200];
        // A kind from a newer CUG, the same name twice, and a number that is no length.
        $this->import($file([$cug, ['name' => 'Lestev', 'kind' => 'ladder', 'distance' => 4, 'offset' => -5.5], ['name' => 'cug  1', 'distance' => 9]]));
        self::assertSame(
            [['Cug 1', 'fly_bar', 1500, null, 12000, 6250, 200], ['Lestev', 'fly_bar', 4000, -5500, null, null, null]],
            array_map(static fn (Bar $bar): array => [$bar->name, $bar->kind->value, $bar->distance, $bar->offset, $bar->length, $bar->height, $bar->load], $this->only()->getActiveSpaces()[0]->getBars()),
        );

        // Again, and nothing is new. A file from before there were bars takes none away.
        $this->upload($file([$cug, ['name' => 'Lestev', 'kind' => 'ladder', 'distance' => 4, 'offset' => -5.5]]));
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');
        $this->upload(SampleExchange::json([SampleExchange::venue(['id' => $ids[0], 'spaces' => [SampleExchange::space(['id' => $ids[1]])]])]));
        self::assertSelectorTextContains('.import-candidate', 'ničesar novega');

        // Another height is one change, with all the bars in it.
        $page = $this->upload($file([[...$cug, 'height' => 7]]));
        self::assertCount(1, $page->filter('.import-candidate input[name*="keys"]'));
        self::assertStringContainsString('Cug 1: cug, od roba 1,5 m, dolžina 12 m, višina 7 m, 200 kg', $page->filter('.import-candidate')->text());

        $page = $this->upload($file([['name' => 'Cug 1', 'length' => 0], ['kind' => 'truss']]));
        self::assertStringContainsString('Dolžina (m)', $page->filter('main')->text());
    }

    public function testABarKeepsItsTurnThroughAFile(): void
    {
        $this->editor();
        $ids = [SampleExchange::id(), SampleExchange::id()];
        $file = static fn (array $bars): string => SampleExchange::json([SampleExchange::venue(['id' => $ids[0], 'spaces' => [SampleExchange::space(['id' => $ids[1], 'bars' => $bars])]])]);
        $truss = ['name' => 'Truss levo', 'kind' => 'truss', 'distance' => 4, 'offset' => -5, 'length' => 6, 'angle' => 90.0];
        // Degrees as another program may write them, and a file from before bars could be turned.
        $this->import($file([$truss, ['name' => 'Cug 1', 'distance' => 1.5]]));
        self::assertSame([['Cug 1', null], ['Truss levo', 90]], array_map(static fn (Bar $bar): array => [$bar->name, $bar->angle], $this->only()->getActiveSpaces()[0]->getBars()));
        $out = $this->export([$this->only()]);
        self::assertSame([1, 1], [preg_match_all('/"angle":\s*90\b/', $out), preg_match_all('/"angle":\s*null\b/', $out)]);

        // Turned back is a change, and it says how the bar was.
        $page = $this->upload($file([[...$truss, 'angle' => 45], ['name' => 'Cug 1', 'distance' => 1.5]]));
        self::assertStringContainsString('Truss levo: truss, od roba 4 m, od sredine 5 m levo, dolžina 6 m, zasuk 45°', $page->filter('.import-candidate')->text());
        $page = $this->upload($file([[...$truss, 'angle' => 120]]));
        self::assertStringContainsString('Zasuk (°)', $page->filter('main')->text());
    }

    /** From A to B to C: C still knows that it is A's venue, also when it later hears from A itself. */
    public function testAThirdInstallationKnowsWhereItBegan(): void
    {
        $this->editor();
        $idAtA = SampleExchange::id();
        $atA = SampleExchange::venue(['id' => $idAtA, 'provenance' => ['confidence' => 'low', 'notes' => 'Pravi A.']]);
        $fromA = SampleExchange::json([$atA]);
        $this->import($fromA);
        // B gives it another name, so only the origin can tell.
        $this->only()->setName('Čisto drugo ime')->setCity('Drugje');
        $this->em()->flush();
        $b = $this->only()->getId()->toRfc4122();
        $fromB = $this->export([$this->only()]);
        $sourceB = $this->column('SELECT id FROM installation')[0];

        $this->elsewhere();
        $this->import($fromB);
        $venue = $this->only();
        self::assertSame([SampleExchange::SOURCE.'/'.$idAtA, $sourceB.'/'.$b], array_map(
            static fn ($origin): string => $origin->getSourceId().'/'.$origin->getRecordId(),
            array_values($venue->getOrigins()->toArray()),
        ));
        self::assertTrue($venue->isUncertain(), 'The doubts of the first come along.');

        $this->upload($fromA);
        self::assertSelectorTextContains('.import-about', 'že uvoženo');
        $this->upload($fromB);
        self::assertSelectorTextContains('.import-about', 'že uvoženo');
    }

    // Links

    public function testLinksCanBeAddedChangedAndRemoved(): void
    {
        $venue = $this->venue($this->editor(), 'sever', true);
        $this->get('/venues/'.$venue->getId().'/links/new');
        $this->submit('venue_link', ['title' => 'Tloris', 'url' => 'javascript:alert(1)', 'kind' => 'plan']);
        self::assertResponseStatusCodeSame(422);
        $this->submit('venue_link', ['title' => 'Tloris', 'url' => 'example.org/tloris.pdf', 'kind' => 'plan']);
        self::assertResponseStatusCodeSame(303);

        $link = $this->again($venue)->getLinks()[0];
        self::assertInstanceOf(VenueLink::class, $link);
        self::assertSame(['https://example.org/tloris.pdf', LinkKind::Plan], [$link->getUrl(), $link->getKind()]);
        $page = $this->get('/venue-links/'.$link->getId().'/edit');
        $this->client->submit($page->filter('form[action$="/remove"]')->form());
        self::assertSame(0, $this->rows('venue_link'));
    }

    // Console

    public function testTheConsoleDoesTheSame(): void
    {
        $user = $this->user('eva', ['sever' => CrewRole::Editor]);
        $this->venue($user, 'sever', true, 'Kulturni dom')->setCity('Izmislek');
        $this->em()->flush();
        $id = SampleExchange::id();
        $file = $this->path(SampleExchange::json([SampleExchange::venue(['id' => $id, 'name' => 'Nova', 'city' => 'Drugje', 'address' => 'Stara 1', 'provenance' => ['confidence' => 'low']]), SampleExchange::venue()]));
        $options = ['file' => $file, '--user' => 'eva@example.org', '--crew' => 'sever'];
        $command = $this->command();

        self::assertSame(0, $command->execute([...$options, '--dry-run' => true]), $command->getDisplay());
        self::assertStringContainsString('low confidence', $command->getDisplay());
        self::assertStringContainsString('looks like Kulturni dom', $command->getDisplay());
        self::assertSame(1, $this->rows('venue'));

        self::assertSame(0, $command->execute($options), $command->getDisplay());
        self::assertStringContainsString('1 added, 0 updated, 1 left', $command->getDisplay());
        self::assertSame(1, $this->rows('venue', "name = 'Nova' AND visibility = 'crew' AND created_by_id IS NOT NULL AND last_checked_at IS NULL"));
        self::assertSame(0, $command->execute($options));
        self::assertStringContainsString('0 added, 0 updated, 2 left', $command->getDisplay());

        $newer = $this->path(SampleExchange::json([SampleExchange::venue(['id' => $id, 'name' => 'Nova', 'city' => 'Drugje', 'address' => 'Nova 2', 'phone' => '01 000'])]));
        self::assertSame(0, $command->execute([...$options, 'file' => $newer, '--fill' => true]));
        self::assertSame(['Stara 1/01 000'], $this->column("SELECT address || '/' || phone FROM venue WHERE name = 'Nova'"));
        self::assertSame(0, $command->execute([...$options, 'file' => $newer, '--replace' => true]));
        self::assertSame(['Nova 2/01 000'], $this->column("SELECT address || '/' || phone FROM venue WHERE name = 'Nova'"));
    }

    public function testTheConsoleHasNoMoreRightsThanTheUser(): void
    {
        $this->user('vida', ['sever' => CrewRole::Viewer]);
        $file = $this->path(SampleExchange::json());
        $command = $this->command();
        foreach ([['--user' => 'nihce@example.org'], [], ['--user' => 'vida@example.org', '--crew' => 'sever'], ['--user' => 'vida@example.org', '--everyone' => true], ['--user' => 'vida@example.org', '--crew' => 'jug']] as $options) {
            self::assertSame(2, $command->execute(['file' => $file, ...$options]), $command->getDisplay());
        }
        self::assertSame(1, $command->execute(['file' => $this->path('{}'), '--user' => 'vida@example.org']));
        $bad = $this->path(SampleExchange::json([SampleExchange::venue(), SampleExchange::venue(['name' => null])]));
        self::assertSame(1, $command->execute(['file' => $bad, '--user' => 'vida@example.org']));
        self::assertStringContainsString('Name: is missing.', $command->getDisplay());
        self::assertSame(0, $this->rows('venue'));
        self::assertSame(0, $command->execute(['file' => $bad, '--user' => 'vida@example.org', '--skip-invalid' => true]));
        self::assertSame(1, $this->rows('venue'));
    }

    // Helpers

    private function editor(): User
    {
        $user = $this->user('eva', ['sever' => CrewRole::Editor]);
        $this->signIn($user);

        return $user;
    }

    /** Uploads a file and opens the preview. */
    private function upload(string $json): Crawler
    {
        $this->get('/venues/import');
        $this->submit('import_file', [], ['file' => SampleExchange::upload($json)]);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * Sends the preview as it is, or with these choices.
     *
     * @param array<int, string>       $choices
     * @param array<int, list<string>> $keys
     */
    private function send(Crawler $page, array $choices = [], array $keys = []): void
    {
        $form = $page->filter('#import')->form();
        $values = $form->getPhpValues();
        $decisions = $values['decisions'];
        \assert(\is_array($decisions));
        foreach ($choices as $number => $choice) {
            \assert(\is_array($decisions[$number]));
            $decisions[$number]['choice'] = $choice;
            $decisions[$number]['keys'] = [explode(':', $choice)[1] ?? '' => $keys[$number] ?? []];
        }
        $this->client->request('POST', $form->getUri(), [...$values, 'decisions' => $decisions]);
    }

    private function import(string $json): void
    {
        $this->send($this->upload($json));
        self::assertResponseStatusCodeSame(303);
    }

    /**
     * @param list<Venue>           $venues
     * @param array<string, string> $more
     */
    private function export(array $venues, array $more = []): string
    {
        $token = $this->get('/venues/export')->filter('main input[name="_token"]')->attr('value');
        $this->client->request('POST', '/venues/export', ['_token' => $token, 'venues' => array_map(static fn (Venue $venue): string => $venue->getId()->toRfc4122(), $venues), ...$more]);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    private function only(): Venue
    {
        $this->em()->clear();
        $venues = $this->em()->getRepository(Venue::class)->findAll();
        self::assertCount(1, $venues);

        return $venues[0];
    }

    private function seating(): SeatingPlan
    {
        $plan = $this->em()->getRepository(SeatingPlan::class)->findOneBy([]);
        self::assertNotNull($plan);

        return $plan;
    }

    private function filled(User $user, string $crew, bool $everyone): Venue
    {
        $venue = $this->venue($user, $crew, $everyone);
        $venue->setAddress('Izmišljena 1')->setLatitude(46.05)->setLongitude(14.5)->setWebsite('https://example.org/')->setPhone('01 000')->setEmail('info@example.org')->setAccess("Vrata\r\nzadaj")->setRemarks('**Pozor**');
        $venue->getActiveSpaces()[0]->setStageWidth('12.5')->setStageDepth('8')->setStageHeight('6.25')->setCapacity(300)->setPower('63 A')->setDmxPoints('4')->setRigging('12 cugov')->setRemarks('Črn pod')->setBars([
            Bar::fromArray(['name' => 'Cug 1', 'kind' => 'fly_bar', 'distance' => 1500, 'length' => 12000, 'height' => 6250, 'load' => 200]),
            Bar::fromArray(['name' => 'Most', 'kind' => 'bridge', 'distance' => -3000]),
            Bar::fromArray(['name' => 'Stolp levo', 'kind' => 'boom', 'distance' => 2000, 'offset' => -6500, 'height' => 3000]),
        ]);
        $this->equipment($venue)->setSpace($venue->getActiveSpaces()[0])->setLocation('Cug 2')->setRemarks('Dva brez filtrov');
        $this->equipment($venue, 'SM58')->setKind(EquipmentKind::SoundMicrophone)->setCategory(null);
        $venue->addLink(new VenueLink($venue)->setTitle('Tloris')->setUrl('https://example.org/tloris.pdf')->setKind(LinkKind::Plan)->setFormat('pdf'));
        $this->plan($venue, [['name' => 'Parter', 'rows' => "1-3: 1-12 | 13-24\r\n\r\n4: 1-10 _ _ | 13-24", 'accessible' => '4: 1 24'], ['name' => 'Loža 1', 'side' => 'left', 'rows' => '1: 1-4', 'restricted' => '1: 4']])->setRemarks('Brez jame.');
        $origin = $venue->originFrom(Uuid::v4(), Uuid::v4());
        $origin->setSourceName('Prvi vir');
        $origin->describe(Confidence::Medium, new \DateTimeImmutable('2026-05-01'), 'Po načrtu.', ['https://example.org/vir'], new \DateTimeImmutable());
        $this->em()->flush();

        return $venue;
    }

    /** As if this were another installation: with an id of its own, and without any venues. */
    private function elsewhere(): void
    {
        $this->db()->executeStatement('DELETE FROM venue');
        $this->db()->executeStatement('DELETE FROM venue_import');
        $this->db()->executeStatement('UPDATE installation SET id = gen_random_uuid()');
        $this->em()->clear();
        self::assertCount(1, $this->em()->getRepository(Installation::class)->findAll());
    }

    /** What stays the same on the way: everything but the ids, the times and who passed it on. */
    private function withoutIds(string $json): mixed
    {
        $data = json_decode($json, true);
        \assert(\is_array($data) && \is_array($data['venues']) && \is_array($data['venues'][0]));
        $venue = $data['venues'][0];
        \assert(\is_array($venue['spaces']) && \is_array($venue['spaces'][0]) && \is_array($venue['equipment']) && \is_array($venue['equipment'][0]) && \is_array($venue['equipment'][1]) && \is_array($venue['origins']));
        self::assertSame($venue['spaces'][0]['id'], $venue['equipment'][0]['space_id']);
        \assert(\is_array($venue['spaces'][0]['seating']) && \is_array($venue['spaces'][0]['seating'][0]));
        unset($venue['id'], $venue['updated_at'], $venue['spaces'][0]['id'], $venue['spaces'][0]['seating'][0]['id'], $venue['equipment'][0]['id'], $venue['equipment'][0]['space_id'], $venue['equipment'][1]['id']);
        $venue['origins'] = [$venue['origins'][0]];

        return $venue;
    }

    private function command(): CommandTester
    {
        return new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:venues:import'));
    }

    private function path(string $json): string
    {
        return SampleExchange::upload($json)->getPathname();
    }
}
