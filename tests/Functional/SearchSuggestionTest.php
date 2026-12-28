<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;
use App\Search\Search;
use Symfony\Component\DomCrawler\Crawler;

/** What opens under the search field. Who sees what is in VisibilityTest. */
final class SearchSuggestionTest extends AppTestCase
{
    public function testTheClosestNamesComeFirst(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue($user, 'sever', true, 'Avditorij')->setRemarks('Ključ je v gledališču Škrat.');
        $this->venue($user, 'sever', true, 'Mestni Škrat');
        $this->venue($user, 'sever', true, 'Škratova dvorana');
        $this->show($user, 'sever', false, 'Škrat gre na turnejo');
        $this->em()->flush();
        $this->signIn($user);

        $page = $this->get('/search/suggestions?q=skrat');
        self::assertSame(['Škratova dvorana', 'Mestni Škrat', 'Avditorij', 'Škrat gre na turnejo'], $page->filter('[role=group] a > span:first-child')->each(static fn (Crawler $one): string => $one->text()));
        self::assertSame(['Prizorišča', 'Predstave'], $page->filter('[role=group] > p')->each(static fn (Crawler $one): string => $one->text()));
        self::assertSame('/search?q=skrat', $page->filter('.suggestion-all')->attr('href'));
        $ids = $page->filter('[role=option]')->each(static fn (Crawler $one): string => (string) $one->attr('id'));
        self::assertSame($ids, array_unique($ids), 'The field points at the chosen one by its id.');
        self::assertCount(0, $page->filter('header'), 'Only the list.');
    }

    public function testOnlyAFewOfEachKind(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        foreach (range(1, Search::SUGGESTIONS + 2) as $number) {
            $this->venue($user, 'sever', true, 'Dvorana '.$number);
        }
        $this->signIn($user);
        self::assertCount(Search::SUGGESTIONS, $this->get('/search/suggestions?q=dvor')->filter('[role=group] a'));
        self::assertCount(Search::SUGGESTIONS + 2, $this->get('/search?q=dvor')->filter('main .row-title'), 'The page has them all.');
    }

    public function testNothingToSuggest(): void
    {
        $this->signIn($this->user('nina', ['sever' => CrewRole::Editor]));
        foreach (['', '%', '<b>x'] as $query) {
            $page = $this->get('/search/suggestions?q='.rawurlencode($query));
            self::assertResponseIsSuccessful();
            self::assertCount(0, $page->filter('[role=option], b'), $query);
        }
    }

    public function testNobodyElseGetsThem(): void
    {
        $this->get('/search/suggestions?q=dvorana');
        self::assertResponseRedirects('/login');
    }
}
