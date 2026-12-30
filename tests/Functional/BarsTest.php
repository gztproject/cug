<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Space;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Stage\Bar;
use Symfony\Component\DomCrawler\Crawler;

final class BarsTest extends AppTestCase
{
    private const array CUG = ['name' => 'Cug 1', 'kind' => 'fly_bar', 'distance' => '1.5', 'offset' => '', 'length' => '12', 'height' => '6.25', 'load' => '200'];
    private const array EMPTY = ['name' => '', 'kind' => 'fly_bar', 'distance' => '', 'offset' => '', 'length' => '', 'height' => '', 'load' => ''];

    public function testBarsAreTypedInMetresAndDrawnWhereTheyHang(): void
    {
        $venue = $this->venueOfNina();
        $venue->getActiveSpaces()[0]->setStageWidth('10')->setStageDepth('8');
        $this->em()->flush();
        $page = $this->get('/venues/'.$venue->getId());
        self::assertCount(0, $page->filter('.bars'));
        $page = $this->client->click($page->filter('#stage a[href$="/bars"]')->link());
        // Rows to type into, also without JavaScript.
        self::assertCount(3, $page->filter('.bar-rows > .bar-row'));

        $page = $this->submitBars([
            ['name' => 'Stolp levo', 'kind' => 'boom', 'distance' => '2', 'offset' => '-5.6', 'length' => '', 'height' => '3', 'load' => ''],
            self::EMPTY,
            self::CUG,
            ['name' => ' Most v dvorani ', 'kind' => 'bridge', 'distance' => '-3', 'offset' => '', 'length' => '8', 'height' => '', 'load' => ''],
            self::EMPTY,
        ]);

        // From the audience to the back wall, and in millimetres, as a venue file counts.
        self::assertSame(
            [['Most v dvorani', 'bridge', -3000, null, 8000, null, null], ['Cug 1', 'fly_bar', 1500, null, 12000, 6250, 200], ['Stolp levo', 'boom', 2000, -5600, null, 3000, null]],
            array_map(static fn (Bar $bar): array => [$bar->name, $bar->kind->value, $bar->distance, $bar->offset, $bar->length, $bar->height, $bar->load], $this->space($venue)->getBars()),
        );
        self::assertSelectorTextContains('.bars summary', 'Cugi in cevi (3)');
        self::assertSame(
            ['Most v dvorani Most −3 m 8 m', 'Cug 1 Cug 1,5 m 12 m 6,25 m 200 kg', 'Stolp levo Stolp 2 m 5,6 m levo 3 m'],
            $page->filter('.bars-table tbody tr')->each(static fn (Crawler $row): string => (string) preg_replace('/\s+/u', ' ', trim($row->text()))),
        );
        self::assertCount(3, $page->filter('.ground-plan .plan-bar'));
        self::assertCount(2, $page->filter('.ground-plan .plan-bar.is-flown line'));
        self::assertCount(1, $page->filter('.ground-plan .plan-bar.is-floor rect'));
        self::assertStringContainsString('3 cevi', (string) $page->filter('.ground-plan svg')->attr('aria-label'));

        // The same on the sheet for printing, and what was typed comes back for another look.
        $sheet = $this->get('/venues/'.$venue->getId().'/sheet');
        self::assertCount(3, $sheet->filter('.bars-table tbody tr'));
        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        self::assertInputValueSame('bars[bars][0][name]', 'Most v dvorani');
        self::assertInputValueSame('bars[bars][0][distance]', '-3.00');
        self::assertInputValueSame('bars[bars][1][height]', '6.25');
        self::assertSame(['Space'], $this->column("SELECT DISTINCT subject_type FROM activity_entry WHERE action = 'changed'"));
    }

    public function testBarsWithoutAMeasuredStageAreDrawnAroundTheEdge(): void
    {
        $venue = $this->venueOfNina();
        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        $page = $this->submitBars([self::CUG]);

        self::assertCount(1, $page->filter('.ground-plan .plan-bar line'));
        self::assertCount(0, $page->filter('.ground-plan .plan-floor'));
        self::assertStringContainsString('Cugi in cevi od zgoraj', (string) $page->filter('.ground-plan svg')->attr('aria-label'));
        self::assertCount(0, $page->filter('#stage .empty'));
    }

    public function testMistakesAreExplainedAndNothingIsSaved(): void
    {
        $venue = $this->venueOfNina();
        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        $page = $this->submitBars([
            self::CUG,
            [...self::CUG, 'name' => 'cug  1', 'length' => '0'],
            [...self::EMPTY, 'distance' => '4'],
            [...self::CUG, 'name' => 'Cug 3', 'distance' => '5000000', 'height' => '500', 'load' => '-4'],
        ], 422);

        self::assertSelectorTextContains('main', 'Ime »cug 1« je vpisano dvakrat.');
        foreach (['1_length' => 'Dolžina mora biti večja od nič.', '3_distance' => 'Ta razdalja je prevelika.', '3_height' => 'Ta višina je prevelika.', '3_load' => 'Nosilnost je med 0 in 100 000 kg.'] as $field => $message) {
            self::assertStringContainsString($message, (string) $page->filter('#bars_bars_'.$field)->closest('.field-invalid')?->text());
        }
        self::assertCount(1, $page->filter('#bars_bars_2_name[aria-invalid]'));
        self::assertSame([], $this->space($venue)->getBars());

        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        $this->submitBars(array_map(static fn (int $number): array => [...self::EMPTY, 'name' => 'Cug '.$number], range(1, Space::MOST_BARS + 1)), 422);
        self::assertSelectorTextContains('main', 'Največ je lahko 150 vrstic.');
        // All of them gone is no mistake.
        $this->space($venue)->setBars([Bar::fromArray(['name' => 'Cug 1'])]);
        $this->em()->flush();
        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        $this->submitBars([]);
        self::assertSame([], $this->space($venue)->getBars());
    }

    public function testOnlyWhoMayChangeTheVenueChangesItsBars(): void
    {
        $venue = $this->venueOfNina();
        $this->space($venue)->setBars([Bar::fromArray(['name' => 'Cug 1', 'distance' => 1000])]);
        $this->em()->flush();
        $this->signIn($this->user('gost', ['sever' => CrewRole::Viewer]));

        $page = $this->get('/venues/'.$venue->getId());
        self::assertSelectorTextContains('.bars-table', 'Cug 1');
        self::assertCount(0, $page->filter('a[href$="/bars"]'));
        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        self::assertResponseStatusCodeSame(403);
    }

    private function venueOfNina(): Venue
    {
        $nina = $this->user('nina', ['sever' => CrewRole::Administrator]);
        $this->signIn($nina);

        return $this->venue($nina, 'sever', true);
    }

    private function space(Venue $venue): Space
    {
        $this->em()->clear();
        $space = $this->em()->getRepository(Venue::class)->find($venue->getId())?->getActiveSpaces()[0] ?? null;
        \assert($space instanceof Space);

        return $space;
    }

    /** @param list<array<string, string>> $bars */
    private function submitBars(array $bars, int $status = 303): Crawler
    {
        $form = $this->client->getCrawler()->filter('form[name="bars"]')->form();
        $values = $form->getPhpValues();
        \assert(\is_array($values['bars']));
        $values['bars']['bars'] = $bars;
        $this->client->request('POST', $form->getUri(), $values);
        self::assertResponseStatusCodeSame($status);

        return 303 === $status ? $this->client->followRedirect() : $this->client->getCrawler();
    }
}
