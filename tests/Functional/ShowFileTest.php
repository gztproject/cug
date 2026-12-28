<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\Show;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use App\Tests\Support\SampleShows;
use Symfony\Component\DomCrawler\Crawler;

/** Shows of Linux Show Player, as the page of the file shows them. */
final class ShowFileTest extends AppTestCase
{
    private User $editor;
    private Show $show;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->show = $this->show($this->editor, 'sever', false);
        $this->signIn($this->editor);
    }

    public function testThePageListsTheCuesAndWhatToCheck(): void
    {
        $page = $this->get('/files/'.$this->file(SampleShows::theatre())->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', '5 cuejev.');
        self::assertCount(5, $page->filter('.cues > li'));

        $rain = $page->filter('#cue-1');
        self::assertStringContainsString('Ko Ana odpre okno.', $rain->text());
        self::assertSame('Ana', $rain->filter('.cue-text strong')->text());
        self::assertSame('#2f6f4f', $rain->filter('circle')->attr('fill'));
        self::assertSame(['Posnetek' => 'Dež.wav, 2:13, ponavlja se brez konca', 'Glasnost' => '-6 dB', 'Vzpenjanje' => '4 s', 'Pojemanje' => '2,5 s'], array_map(static fn (string $fact): string => str_replace('−', '-', $fact), $this->facts($rain)));
        self::assertSame(['Naredi' => 'Ustavi s pojemanjem: 1 Dež'], $this->facts($page->filter('#cue-2')));
        self::assertSame('po 1,5 s zažene naslednjega', $this->facts($page->filter('#cue-3'))['Potem']);
        self::assertSame(['Vsebina' => 'luci --vse 0'], $this->facts($page->filter('#cue-4')));

        self::assertSelectorTextContains('.cue-warnings h3', 'Pred predstavo preveri 5 stvari');
        self::assertSelectorTextContains('.cue-warnings', '3 Grom: posnetek je zunaj mape predstave: /home/tehnik/Prenosi/Grom blizu.wav');
        self::assertSame('#cue-3', $page->filter('.cue-warnings a')->first()->attr('href'));
    }

    public function testNothingFromTheFileBecomesMarkup(): void
    {
        $page = $this->get('/files/'.$this->file(SampleShows::show([
            'name' => '<img src=x onerror=alert(1)>', 'description' => '<script>alert(1)</script>[klik](javascript:alert(1)) ![x](https://example.org/x.png)',
            '_type_' => '<b>Vrsta</b>', 'next_action' => '<i>x</i>', 'default_start_action' => '<i>x</i>', 'triggers' => ['<i>ob</i>' => [['cue-0', '<i>x</i>']]],
        ]))->getId());
        self::assertResponseIsSuccessful();
        $cue = $page->filter('#cue-1');
        self::assertCount(0, $cue->filter('img, script, b, i, a[href^="javascript"]'));
        self::assertStringContainsString('<img src=x onerror=alert(1)>', $cue->text());
    }

    public function testAFileThatIsNoShowCanStillBeDownloaded(): void
    {
        $page = $this->get('/files/'.$this->file('to ni predstava')->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'To ni predstava programa Linux Show Player');
        self::assertCount(0, $page->filter('.cues'));
        self::assertCount(1, $page->filter('.actions a.button-primary'));
    }

    public function testShowsWhatChangedBetweenTwoVersions(): void
    {
        $file = $this->file(SampleShows::show(['id' => 'a', 'name' => 'Dež', ...SampleShows::sound('dez.wav')], ['id' => 'b', 'name' => 'Grom']));
        $path = '/files/'.$file->getId();
        self::assertStringNotContainsString('Primerjaj', $this->get($path)->filter('main')->text());
        $this->submit('revision', [], ['file' => SampleFiles::upload('zvok.lsp', SampleShows::show(['id' => 'a', 'name' => 'Dež', 'fadeout_duration' => 3, ...SampleShows::sound('dez.wav', 0.5)], ['id' => 'c', 'name' => 'Veter']))]);
        self::assertResponseStatusCodeSame(303);

        $this->get($path);
        $this->client->clickLink('Primerjaj različici');
        self::assertResponseIsSuccessful();
        $rows = $this->client->getCrawler()->filter('.cues > li');
        self::assertSame(['Dež spremenjen', 'Veter nov', 'Grom odstranjen'], $rows->each(static fn (Crawler $row): string => $row->filter('h3')->text()));
        self::assertSame('3 s', $rows->eq(0)->filter('ins')->last()->text());

        self::assertStringContainsString('Cueji so v obeh različicah enaki.', $this->get($path.'/changes?from=1&to=1')->filter('main')->text());
        foreach (['?from=1&to=9', '?from=0', '?from=x'] as $wrong) {
            $this->get($path.'/changes'.$wrong);
            self::assertResponseStatusCodeSame(404, $wrong);
        }
    }

    public function testOnlyShowsHaveChangesAndOnlyForThoseWhoMaySeeThem(): void
    {
        $plan = $this->attachment($this->show, $this->editor, 'sever', false);
        $this->get('/files/'.$plan->getId().'/changes');
        self::assertResponseStatusCodeSame(404);

        $file = $this->file(SampleShows::theatre());
        $this->signIn($this->user('tilen', ['jug' => CrewRole::Editor]));
        foreach (['', '/changes'] as $page) {
            $this->get('/files/'.$file->getId().$page);
            self::assertResponseStatusCodeSame(404);
        }
    }

    private function file(string $contents): Attachment
    {
        return $this->attachment($this->show, $this->editor, 'sever', false, 'Zvok', SampleFiles::upload('zvok.lsp', $contents));
    }

    /** @return array<string, string> */
    private function facts(Crawler $cue): array
    {
        return array_combine($cue->filter('dt')->each(static fn (Crawler $label): string => $label->text()), $cue->filter('dd')->each(static fn (Crawler $fact): string => $fact->text()));
    }
}
