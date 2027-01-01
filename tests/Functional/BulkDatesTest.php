<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Show;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Form\PerformanceBatchType;

/** Many dates of a show on one page. */
final class BulkDatesTest extends AppTestCase
{
    private User $leader;
    private User $member;
    private Venue $venue;
    private Show $show;
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crew('sever')->setCalendarEnabled(true);
        $this->leader = $this->user('ana', ['sever' => CrewRole::Administrator]);
        $this->member = $this->user('vida', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->leader, 'sever', true);
        $this->show = $this->show($this->leader, 'sever', false);
        $this->path = '/shows/'.$this->show->getId().'/performances/bulk';
    }

    public function testAListOfDatesGoesToTheCalendar(): void
    {
        $other = $this->venue($this->leader, 'sever', false, 'Kino Šiška');
        $this->signIn($this->leader);
        $page = $this->get('/shows/'.$this->show->getId());
        $this->client->click($page->selectLink('Dodaj več datumov')->link());
        self::assertResponseIsSuccessful();
        self::assertSame($this->path, $this->client->getRequest()->getPathInfo());

        $this->submit('performance_batch', ['rows' => [
            1 => ['startsOn' => '2. 4. 2031', 'space' => $this->space($other), 'callTime' => '1400', 'startTime' => '20:00', 'endTime' => '0:30', 'people' => [$this->id($this->leader), $this->id($this->member)]],
            3 => ['startsOn' => '14.3.2031', 'space' => $this->space($this->venue), 'people' => [$this->id($this->member)]],
            // Added in the browser.
            7 => ['startsOn' => '3. 4. 2031', 'space' => $this->space($this->venue)],
        ]]);

        self::assertResponseRedirects('/calendar?month=2031-03', 303, 'To the first of them.');
        self::assertSame('Dodane so 3 izvedbe.', $this->client->followRedirect()->filter('.flash')->text());
        self::assertSame(['2031-03-14 Gledališče Primer  ', '2031-04-02 Kino Šiška 14:00:00 20:00:00', '2031-04-03 Gledališče Primer  '], $this->column(
            "SELECT concat_ws(' ', p.starts_on, v.name, coalesce(p.call_time::text, ''), coalesce(p.start_time::text, '')) FROM performance p JOIN space s ON s.id = p.space_id JOIN venue v ON v.id = s.venue_id ORDER BY p.starts_on",
        ));
        self::assertSame(['2031-03-14 Vida', '2031-04-02 Ana', '2031-04-02 Vida'], $this->column(
            "SELECT concat_ws(' ', p.starts_on, u.name) FROM assignment a JOIN performance p ON p.id = a.performance_id JOIN app_user u ON u.id = a.user_id ORDER BY 1",
        ));
    }

    /** All or nothing: otherwise the same list would be entered twice after a mistake. */
    public function testAMistakeInOneRowSavesNothingAndLosesNothing(): void
    {
        $this->signIn($this->leader);
        $this->get($this->path);
        $page = $this->submit('performance_batch', ['usual' => ['startTime' => '19:30'], 'rows' => [
            0 => ['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue), 'people' => [$this->id($this->member)]],
            // Nothing but a day that doesn't exist: still a row that somebody meant.
            1 => ['startsOn' => '31. 2. 2031'],
            2 => ['startsOn' => '15. 3. 2031', 'callTime' => '20:00', 'startTime' => '19:30'],
            4 => ['space' => $this->space($this->venue)],
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->rows('performance'));
        $rows = $page->filter('.date-rows > li');
        self::assertSame([[], ['Vpiši dan kot 27. 12. 2026.', 'Izberi prizorišče.'], ['Izberi prizorišče.', 'Začetek ne more biti pred zborom ekipe.'], ['Vpiši dan.']], $rows->each(
            static fn ($row): array => $row->filter('.form-error')->each(static fn ($error): string => $error->text()),
        ));
        self::assertCount(0, $page->filter('form > .form-error'), 'Nothing about the rows that stayed empty.');
        self::assertSame('31. 2. 2031', $rows->eq(1)->filter('[data-cell=day] input')->attr('value'));
        self::assertSame('Vida', $rows->eq(0)->filter('summary')->text());
        self::assertSame('19:30', $page->filter('.usual [data-cell=start] input')->attr('value'));
    }

    public function testWhatIsUsualIsNotSavedByItself(): void
    {
        $this->signIn($this->leader);
        $this->get($this->path);
        $this->submit('performance_batch', ['usual' => ['space' => $this->space($this->venue), 'startTime' => '19:30', 'people' => [$this->id($this->leader)]]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'Vpiši vsaj en dan.');

        $this->submit('performance_batch', ['rows' => [['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)]]]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(1, $this->rows('performance', 'start_time IS NULL'));
        self::assertSame(0, $this->rows('assignment'));
    }

    public function testThereIsAnEndToIt(): void
    {
        $this->signIn($this->leader);
        $this->get($this->path);
        $this->submit('performance_batch', ['rows' => array_fill(0, PerformanceBatchType::MOST + 1, ['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)])]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'Naenkrat gre največ 200 datumov.');
    }

    /** A garden or a square among the venues of a tour. */
    public function testSomeOfThemAreNotAtAVenue(): void
    {
        $this->signIn($this->leader);
        $page = $this->get($this->path);
        self::assertCount(0, $page->filter('.date-row .is-once'), 'Most are at a venue.');
        self::assertStringContainsString('»%s«, samo za enkrat', (string) $page->filter('.date-rows .typeahead')->attr('data-typeahead-other-value'));
        $page = $this->submit('performance_batch', ['rows' => [
            ['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)],
            ['startsOn' => '15. 3. 2031', 'placeAddress' => 'Izmišljena pot 3, 2250 Ptuj'],
            ['startsOn' => '16. 3. 2031', 'space' => $this->space($this->venue), 'placeName' => 'Grajski trg'],
            // Without a day it isn't left out, because somebody meant it.
            ['placeName' => 'Grajski trg'],
        ]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([[], ['Izberi prizorišče.'], ['Izbrano je tudi prizorišče. Počisti eno ali drugo.'], ['Vpiši dan.']], $page->filter('.date-rows > li')->each(
            static fn ($row): array => $row->filter('.form-error')->each(static fn ($error): string => $error->text()),
        ));
        self::assertSame([0, 1, 1, 1], $page->filter('.date-rows > li')->each(static fn ($row): int => $row->filter('.is-once')->count()));
        self::assertSame(0, $this->rows('performance'));

        $this->get($this->path);
        $this->submit('performance_batch', ['rows' => [
            ['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)],
            ['startsOn' => '15. 3. 2031', 'placeName' => 'Vrt pri Primerovih', 'placeAddress' => 'Izmišljena pot 3, 2250 Ptuj', 'people' => [$this->id($this->member)]],
            ['startsOn' => '16. 3. 2031', 'space' => '', 'placeName' => 'Grajski trg', 'placeAddress' => ''],
        ]]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(['2031-03-14|venue', '2031-03-15|Vrt pri Primerovih|Izmišljena pot 3, 2250 Ptuj', '2031-03-16|Grajski trg'], $this->column(
            "SELECT concat_ws('|', starts_on, CASE WHEN space_id IS NULL THEN NULL ELSE 'venue' END, place_name, place_address) FROM performance ORDER BY starts_on",
        ));
        self::assertSame([1, 1], [$this->rows('venue'), $this->rows('assignment')]);
    }

    /** Editors plan the performances, and whoever leads the crew says who works. */
    public function testAnEditorEntersDatesWithoutPeople(): void
    {
        $this->signIn($this->member);
        $page = $this->get($this->path);
        self::assertCount(0, $page->filter('[data-cell=people]'));
        $row = ['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)];
        $this->submit('performance_batch', ['rows' => [[...$row, 'people' => [$this->id($this->member)]]]]);
        self::assertResponseStatusCodeSame(422);
        $this->get($this->path);
        $this->submit('performance_batch', ['rows' => [$row]]);
        self::assertResponseStatusCodeSame(303);
        self::assertSame([1, 0], [$this->rows('performance'), $this->rows('assignment')]);
    }

    public function testOnlyVenuesAndPeopleThatFit(): void
    {
        $hidden = $this->venue($this->leader, null, false, 'Skrito');
        $stranger = $this->user('tine', ['jug' => CrewRole::Editor]);
        $this->signIn($this->leader);
        self::assertStringNotContainsString('Skrito', $this->get($this->path)->html());
        foreach ([['space' => $this->space($hidden)], ['people' => [$this->id($stranger)]]] as $wrong) {
            $this->get($this->path);
            $this->submit('performance_batch', ['rows' => [['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue), ...$wrong]]]);
            self::assertResponseStatusCodeSame(422);
        }
        self::assertSame(0, $this->rows('performance'));
    }

    public function testWithoutACalendarThereAreOnlyDaysAndVenues(): void
    {
        $this->crew('sever')->setCalendarEnabled(false);
        $this->em()->flush();
        $this->signIn($this->leader);
        self::assertCount(0, $this->get($this->path)->filter('[data-cell=call], [data-cell=people]'));
        $this->submit('performance_batch', ['rows' => [['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)]]]);
        self::assertResponseRedirects('/shows/'.$this->show->getId().'#performances', 303);
        self::assertSame(['confirmed'], $this->column('SELECT status FROM performance'), 'Agreed, unless somebody says otherwise.');
    }

    /** A tour is entered while its dates are still only held. */
    public function testAllOfThemAsOptions(): void
    {
        $this->signIn($this->leader);
        $page = $this->get($this->path);
        self::assertSame(['confirmed', 'option'], $page->filter('[name="performance_batch[status]"]')->each(static fn ($choice): string => (string) $choice->attr('value')), 'Nobody enters a list of dates that are off.');
        $this->submit('performance_batch', ['status' => 'option', 'rows' => [
            ['startsOn' => '14. 3. 2031', 'space' => $this->space($this->venue)],
            ['startsOn' => '15. 3. 2031', 'space' => $this->space($this->venue)],
        ]]);
        self::assertSame(['option', 'option'], $this->column('SELECT status FROM performance'));
    }

    private function space(Venue $venue): string
    {
        return $venue->getActiveSpaces()[0]->getId()->toRfc4122();
    }

    private function id(User $user): string
    {
        return $user->getId()->toRfc4122();
    }
}
