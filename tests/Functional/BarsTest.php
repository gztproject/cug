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
        // Rows to type into, also without JavaScript. Left empty they are no obstacle: the browser asks for nothing in them.
        self::assertCount(3, $page->filter('.bar-rows > .bar-row'));
        self::assertCount(0, $page->filter('form[name="bars"] [required]'));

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

    /** A truss by a side wall runs along the stage. The distance and the offset say where its middle is. */
    public function testABarCanBeTurnedToRunAlongAWall(): void
    {
        $venue = $this->venueOfNina();
        $this->space($venue)->setStageWidth('10')->setStageDepth('8');
        $this->em()->flush();
        $page = $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        self::assertSelectorTextContains('.hint-list', '90 pa vzdolž odra, kot truss ob stranski steni');
        self::assertCount(3, $page->filter('.bar-rows > .bar-row input[name$="[angle]"]'));

        $truss = ['name' => 'Truss levo', 'kind' => 'truss', 'distance' => '4', 'offset' => '-5', 'length' => '6', 'angle' => '90', 'height' => '5.5', 'load' => ''];
        $page = $this->submitBars([
            self::CUG,
            $truss,
            [...$truss, 'name' => 'Truss desno', 'offset' => '5', 'angle' => '-90'],
            // A boom is one spot, so its turn says nothing, and 0 is the same as nothing.
            ['name' => 'Stolp', 'kind' => 'boom', 'distance' => '2', 'offset' => '-5.6', 'length' => '', 'angle' => '45', 'height' => '', 'load' => ''],
            [...self::CUG, 'name' => 'Cug 2', 'distance' => '3', 'angle' => '0'],
            self::EMPTY,
        ]);

        self::assertSame(
            [['Cug 1', null], ['Stolp', null], ['Cug 2', null], ['Truss levo', 90], ['Truss desno', 90]],
            array_map(static fn (Bar $bar): array => [$bar->name, $bar->angle], $this->space($venue)->getBars()),
        );
        self::assertStringContainsString('Zasuk', $page->filter('.bars-table thead')->text());
        $rows = $page->filter('.bars-table tbody tr')->each(static fn (Crawler $row): string => (string) preg_replace('/\s+/u', ' ', trim($row->text())));
        self::assertSame('Truss levo Truss 4 m 5 m levo 6 m 90° 5,5 m', $rows[3]);
        self::assertSame('Cug 2 Cug 3 m 12 m 6,25 m 200 kg', $rows[2]);
        // On the plan it runs from the audience to the back wall, and its name along it.
        $drawn = $page->filter('.ground-plan .plan-bar')->reduce(static fn (Crawler $bar): bool => str_starts_with($bar->filter('title')->text(), 'Truss levo'));
        $line = $drawn->filter('line');
        self::assertSame($line->attr('x1'), $line->attr('x2'));
        self::assertGreaterThan((float) $line->attr('y2'), (float) $line->attr('y1'));
        self::assertStringStartsWith('rotate(-90 ', (string) $drawn->filter('text')->attr('transform'));
        self::assertCount(2, $page->filter('.ground-plan .plan-bar text[transform]'));

        // It comes back for another look as it was saved.
        $this->get('/spaces/'.$this->space($venue)->getId().'/bars');
        self::assertInputValueSame('bars[bars][3][angle]', '90');
        self::assertInputValueSame('bars[bars][0][angle]', '');
        $page = $this->submitBars([[...$truss, 'angle' => '120']], 422);
        self::assertStringContainsString('Zasuk je lahko od -90 do 90 stopinj.', (string) $page->filter('#bars_bars_0_angle')->closest('.field-invalid')?->text());
        self::assertSame(90, $this->space($venue)->findBar('truss levo')?->angle);
    }

    /** The page shows the stage with what is typed so far. The server draws it, and that saves nothing. */
    public function testThePageDrawsWhatIsTypedWithoutSavingIt(): void
    {
        $venue = $this->venueOfNina();
        $space = $this->space($venue)->getId();
        // Nothing measured yet: nothing to draw, and the page says what it waits for.
        $page = $this->get('/spaces/'.$space.'/bars');
        self::assertSelectorTextContains('.bars-preview', 'Ko vpišeš, kako daleč od roba je katera cev');
        self::assertSame('/spaces/'.$space.'/bars/preview', $page->filter('form[name="bars"]')->attr('data-bars-url-value'));
        $token = $page->filter('[name="bars[_token]"]')->attr('value');
        $typed = [
            [...self::CUG, 'name' => '<b>Cug</b> 1'],
            ['name' => 'Truss levo', 'kind' => 'truss', 'distance' => '4', 'offset' => '-5', 'length' => '6', 'angle' => '90', 'height' => '', 'load' => ''],
            // Half of a row: no name yet, and it is drawn all the same.
            [...self::EMPTY, 'distance' => '3'],
            // A number that can't be is left out, and so is a row with nothing in it.
            [...self::CUG, 'name' => 'Cug 9', 'distance' => '5000000'],
            [...self::CUG, 'name' => 'Cug 8', 'angle' => '120'],
            self::EMPTY,
        ];

        $page = $this->client->request('POST', '/spaces/'.$space.'/bars/preview', ['bars' => ['_token' => $token, 'bars' => $typed]]);
        self::assertResponseIsSuccessful();
        // From the back wall to the audience, as the plan draws them.
        self::assertSame(['Truss levo', '', '<b>Cug</b> 1'], $page->filter('.ground-plan .plan-bar')->each(static fn (Crawler $bar): string => (string) $bar->attr('data-bar')));
        self::assertStringContainsString('&lt;b&gt;Cug&lt;/b&gt; 1', (string) $this->client->getResponse()->getContent());
        self::assertStringStartsWith('rotate(-90 ', (string) $page->filter('.plan-bar[data-bar="Truss levo"] text')->attr('transform'));
        // A piece of a page, and nothing of it was kept.
        self::assertCount(0, $page->filter('form, h1, nav'));
        $this->em()->clear();
        self::assertSame([], $this->space($venue)->getBars());

        // Without a form it is no address, and nothing typed is nothing to draw.
        $this->client->request('POST', '/spaces/'.$space.'/bars/preview');
        self::assertResponseStatusCodeSame(404);
        $page = $this->client->request('POST', '/spaces/'.$space.'/bars/preview', ['bars' => ['_token' => $token, 'bars' => [self::EMPTY]]]);
        self::assertCount(0, $page->filter('svg'));
        self::assertStringContainsString('Ko vpišeš', $page->text());

        // What is saved is drawn when the page opens, and a mistake leaves the drawing with what can be drawn.
        $this->space($venue)->setStageWidth('10')->setStageDepth('8')->setBars([Bar::fromArray(['name' => 'Cug 1', 'distance' => 1500])]);
        $this->em()->flush();
        $page = $this->get('/spaces/'.$space.'/bars');
        self::assertSame(['Cug 1'], $page->filter('.bars-preview .plan-bar')->each(static fn (Crawler $bar): string => (string) $bar->attr('data-bar')));
        $page = $this->submitBars([self::CUG, [...self::CUG, 'name' => 'Cug 2', 'distance' => '5000000'], [...self::CUG, 'name' => 'Cug 3', 'distance' => '3']], 422);
        self::assertSame(['Cug 3', 'Cug 1'], $page->filter('.bars-preview .plan-bar')->each(static fn (Crawler $bar): string => (string) $bar->attr('data-bar')));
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
