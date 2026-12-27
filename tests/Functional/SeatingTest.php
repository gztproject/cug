<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\SeatingPlan;
use App\Entity\Venue;
use App\Enum\CrewRole;
use Opis\JsonSchema\Validator;
use Symfony\Component\DomCrawler\Crawler;

final class SeatingTest extends AppTestCase
{
    private const string PARTER = "1-3: 1-12 | 13-24\n\n4: 1-10 _ _ | _ _ 15-24";

    public function testAPlanIsTypedAndDrawn(): void
    {
        $venue = $this->venueOfNina();
        $page = $this->get('/venues/'.$venue->getId());
        self::assertCount(0, $page->filter('#seating'));
        $this->client->click($page->filter('.missing a[href$="/seating/new"]')->link());
        self::assertInputValueSame('seating_plan[name]', 'Običajna postavitev');
        self::assertInputValueSame('seating_plan[sections][0][name]', 'Parter');

        $page = $this->submitPlan([
            ['name' => 'Parter', 'side' => 'centre', 'rows' => self::PARTER, 'accessible' => '1: 1 24', 'restricted' => ''],
            ['name' => 'Loža', 'side' => 'left', 'rows' => 'A: 1-4', 'accessible' => '', 'restricted' => 'A: 4'],
        ]);
        self::assertSelectorTextContains('.lead', '96 sedežev');
        self::assertCount(96, $page->filter('.seating-figure .seat title'));
        self::assertSame(['Parter, vrsta 1, sedež 1, prostor za voziček', 'Parter, vrsta 1, sedež 24, prostor za voziček'], $page->filter('.seating-figure .seat-accessible title')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame('Loža, vrsta A, sedež 4, omejen pogled', $page->filter('.seating-figure .seat-restricted title')->text());
        self::assertSelectorTextContains('.seating-legend', '2 prostora za vozičke');

        $this->get('/venues/'.$venue->getId());
        self::assertSelectorTextContains('#seating .rows', 'Običajna postavitev');
        self::assertSelectorTextContains('#seating .rows', '96 sedežev');
        self::assertSame(['SeatingPlan'], $this->column("SELECT subject_type FROM activity_entry WHERE subject_type LIKE 'Seat%'"));
    }

    public function testMistakesAreExplainedWhereTheyAre(): void
    {
        $this->plan($this->venueOfNina());
        $this->get('/seating/'.$this->thePlan()->getId().'/edit');
        $page = $this->submitPlan([
            ['name' => 'Parter', 'side' => 'centre', 'rows' => "1: 1-5\n1: 6-9", 'accessible' => '', 'restricted' => ''],
            ['name' => 'parter ', 'side' => 'centre', 'rows' => '1: 1-5', 'accessible' => '2: 1', 'restricted' => ''],
            ['name' => 'Balkon', 'side' => 'centre', 'rows' => '', 'accessible' => '', 'restricted' => ''],
        ], 422);
        foreach (['0_rows' => 'Vrsta 1 je vpisana dvakrat, drugič v 2. vrstici.', '1_accessible' => 'Sedeža 1 v vrsti 2 ni.', '2_rows' => 'Vpiši vsaj eno vrsto.'] as $field => $message) {
            self::assertStringContainsString($message, (string) $page->filter('#seating_plan_sections_'.$field)->closest('.field-invalid')?->text());
        }
        self::assertSelectorTextContains('main', 'Del dvorane »parter« je vpisan dvakrat.');

        $this->get('/seating/'.$this->thePlan()->getId().'/edit');
        $this->submitPlan([], 422);
        self::assertSelectorTextContains('main', 'Vpiši vsaj en del dvorane.');

        $many = array_map(static fn (int $number): array => ['name' => 'Tribuna '.$number, 'side' => 'centre', 'rows' => '1-20: 1-200', 'accessible' => '', 'restricted' => ''], range(1, 3));
        $this->get('/seating/'.$this->thePlan()->getId().'/edit');
        $this->submitPlan($many, 422);
        self::assertSelectorTextContains('main', 'To je več kot 10000 sedežev.');
        self::assertSame([self::PARTER], $this->rowsOf($this->thePlan()));
    }

    public function testThePreviewDrawsWithoutSaving(): void
    {
        $venue = $this->venueOfNina();
        $space = $venue->getActiveSpaces()[0]->getId();
        $page = $this->get('/spaces/'.$space.'/seating/new');
        $token = $page->filter('[name="seating_plan[_token]"]')->attr('value');
        $section = ['name' => '<b>Parter</b>', 'side' => 'centre', 'rows' => '1: 1-7', 'accessible' => '', 'restricted' => ''];

        // Half filled in is no problem: the name comes later.
        $page = $this->client->request('POST', '/spaces/'.$space.'/seating/preview', ['seating_plan' => ['_token' => $token, 'name' => '', 'sections' => [$section]]]);
        self::assertCount(7, $page->filter('.seat'));
        self::assertStringContainsString('&lt;b&gt;Parter&lt;/b&gt;', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/spaces/'.$space.'/seating/preview', ['seating_plan' => ['_token' => $token, 'name' => '', 'sections' => [[...$section, 'rows' => '1: 1-']]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.seating-problems', 'ni jasno, kaj pomeni »1-«');
        self::assertCount(0, $this->client->getCrawler()->filter('svg'));

        $this->client->request('POST', '/spaces/'.$space.'/seating/preview');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->rows('seating_plan'));
    }

    public function testTheOrderOnThePageCounts(): void
    {
        $this->plan($this->venueOfNina());
        $page = $this->get('/seating/'.$this->thePlan()->getId().'/edit');
        $token = $page->filter('[name="seating_plan[_token]"]')->attr('value');
        $section = ['side' => 'centre', 'accessible' => '', 'restricted' => ''];
        // Moved up in the browser, so the second one is sent first.
        $this->client->request('POST', '/seating/'.$this->thePlan()->getId().'/edit', ['seating_plan' => ['_token' => $token, 'name' => 'Obrnjeno', 'remarks' => '', 'sections' => [
            5 => ['name' => 'Jama', 'rows' => '1: 1-3', ...$section],
            0 => ['name' => 'Parter', 'rows' => '1: 1-9', ...$section],
        ]]]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(['1: 1-3', '1: 1-9'], $this->rowsOf($this->thePlan()));
    }

    public function testPretixGetsAPlanItUnderstands(): void
    {
        $this->plan($this->venueOfNina(), [
            ['name' => 'Parter', 'side' => 'centre', 'rows' => self::PARTER, 'accessible' => '1: 1 24', 'restricted' => '1: 24'],
            ['name' => 'Loža 1', 'side' => 'right', 'rows' => 'A: 1-4', 'accessible' => '', 'restricted' => 'A: 4'],
        ]);

        $this->get('/seating/'.$this->thePlan()->getId().'/export/pretix');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('gledalisce-primer-obicajna.pretix.json', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $content = (string) $this->client->getResponse()->getContent();
        $result = new Validator()->validate(json_decode($content, flags: \JSON_THROW_ON_ERROR), (string) file_get_contents(__DIR__.'/../Support/pretix/seating-plan.schema.json'));
        self::assertTrue($result->isValid(), (string) $result->error());

        /** @var array{name: string, categories: list<array{name: string}>, zones: list<array{name: string, position: array{x: float, y: float}, rows: list<array{row_number: string, position: array{x: float, y: float}, seats: list<array{seat_guid: string, seat_number: string, category: string, position: array{x: float, y: float}}>}>}>, size: array{width: int, height: int}} $plan */
        $plan = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Običajna', $plan['name']);
        $names = array_column($plan['categories'], 'name');
        self::assertSame(['Parter, prostor za voziček', 'Parter', 'Parter, prostor za voziček, omejen pogled', 'Loža 1', 'Loža 1, omejen pogled'], $names);
        self::assertSame(['Oder', 'Parter', 'Loža 1'], array_column($plan['zones'], 'name'));

        // What pretix checks besides the schema: every seat has an id of its own. And that a category exists.
        $ids = [];
        foreach ($plan['zones'] as $zone) {
            foreach ($zone['rows'] as $row) {
                foreach ($row['seats'] as $seat) {
                    $ids[] = $seat['seat_guid'];
                    self::assertContains($seat['category'], $names);
                    $x = $zone['position']['x'] + $row['position']['x'] + $seat['position']['x'];
                    $y = $zone['position']['y'] + $row['position']['y'] + $seat['position']['y'];
                    self::assertTrue($x > 0 && $x < $plan['size']['width'] && $y > 0 && $y < $plan['size']['height']);
                }
            }
        }
        self::assertCount(96, $ids);
        self::assertSame($ids, array_values(array_unique($ids)));
        self::assertSame('Parter-1-1', $ids[0]);
        self::assertSame('Loža 1-A-4', $ids[95]);
    }

    public function testATableHasALineForEverySeat(): void
    {
        $this->plan($this->venueOfNina(), [['name' => '=1+1', 'side' => 'centre', 'rows' => 'A: 1-2', 'accessible' => 'A: 2', 'restricted' => '']]);

        $this->get('/seating/'.$this->thePlan()->getId().'/export/csv');
        self::assertSame(
            "\xEF\xBB\xBF\"Del dvorane\";Vrsta;Sedež;\"prostor za voziček\";\"omejen pogled\"\r\n'=1+1;A;1;;\r\n'=1+1;A;2;da;\r\n",
            (string) $this->client->getResponse()->getContent(),
        );
    }

    public function testAVariantBeginsAsACopy(): void
    {
        $venue = $this->venueOfNina();
        $this->plan($venue);
        $page = $this->get('/seating/'.$this->thePlan()->getId());
        $this->client->click($page->selectLink('Naredi različico')->link());
        self::assertInputValueSame('seating_plan[name]', 'Običajna, različica');
        self::assertSelectorTextContains('#seating_plan_sections_0_rows', '1-3: 1-12 | 13-24');

        // Not from somewhere else: that one could be private.
        $elsewhere = $this->plan($this->venue($this->user('tine', ['jug' => CrewRole::Editor]), 'jug', false, 'Skrito gledališče'), name: 'Skrivnost');
        $this->get('/spaces/'.$venue->getActiveSpaces()[0]->getId().'/seating/new?from='.$elsewhere->getId());
        self::assertInputValueSame('seating_plan[name]', 'Običajna postavitev');
    }

    public function testOnlyWhoSeesTheVenueSeesItsPlans(): void
    {
        $nina = $this->user('nina', ['sever' => CrewRole::Editor]);
        $shared = $this->plan($this->venue($nina, 'sever', true));
        $private = $this->plan($this->venue($nina, 'sever', false, 'Skrito gledališče'));
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        foreach (['', '/export/pretix', '/export/csv'] as $page) {
            $this->get('/seating/'.$shared->getId().$page);
            self::assertResponseIsSuccessful();
            $this->get('/seating/'.$private->getId().$page);
            self::assertResponseStatusCodeSame(404);
        }
        $page = $this->get('/seating/'.$shared->getId());
        self::assertCount(0, $page->filter('a[href*="/edit"], a[href*="/seating/new"], form[action*="/records/"], a[href*="/delete"]'));
    }

    public function testArchivingAndDeleting(): void
    {
        $nina = $this->user('nina', ['sever' => CrewRole::Administrator], admin: true);
        $venue = $this->venue($nina, 'sever', false);
        $plan = $this->plan($venue)->getId();
        $this->signInToAdminView($nina);

        $this->client->submit($this->get('/seating/'.$plan)->selectButton('Arhiviraj')->form());
        self::assertResponseRedirects('/seating/'.$plan);
        self::assertCount(0, $this->get('/venues/'.$venue->getId())->filter('#seating .row-link'));
        $this->get('/venues/'.$venue->getId().'/archived');
        self::assertSelectorTextContains('main', 'Običajna');
        $this->client->submit($this->get('/seating/'.$plan)->selectButton('Obnovi')->form());
        self::assertCount(1, $this->get('/venues/'.$venue->getId())->filter('#seating .row-link'));

        $this->client->submit($this->get('/records/seating/'.$plan.'/delete')->filter('main form')->form());
        self::assertResponseRedirects('/venues/'.$venue->getId());
        self::assertSame(0, $this->rows('seating_plan'));
    }

    private function venueOfNina(): Venue
    {
        $nina = $this->user('nina', ['sever' => CrewRole::Administrator]);
        $this->signIn($nina);

        return $this->venue($nina, 'sever', false);
    }

    private function thePlan(): SeatingPlan
    {
        $this->em()->clear();

        return $this->em()->getRepository(SeatingPlan::class)->findOneBy([]) ?? self::fail('There is no plan.');
    }

    /** @return list<string> */
    private function rowsOf(SeatingPlan $plan): array
    {
        return array_column($plan->getSections(), 'rows');
    }

    /** @param list<array<string, string>> $sections */
    private function submitPlan(array $sections, int $status = 303): Crawler
    {
        $form = $this->client->getCrawler()->filter('form[name="seating_plan"]')->form();
        $values = $form->getPhpValues();
        \assert(\is_array($values['seating_plan']));
        $values['seating_plan']['sections'] = $sections;
        $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseStatusCodeSame($status);

        return 303 === $status ? $this->client->followRedirect() : $this->client->getCrawler();
    }
}
