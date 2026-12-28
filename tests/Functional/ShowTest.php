<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Attachment;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use PHPUnit\Framework\Attributes\TestWith;

/** Shows, where they played, and the way there and back. */
final class ShowTest extends AppTestCase
{
    private User $editor;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true, 'Kino Šiška');
        $this->signIn($this->editor);
    }

    public function testAShowIsFilledInAndLinkedBothWays(): void
    {
        $this->get('/shows/new');
        $this->submit('show', ['title' => 'Hlapci', 'company' => 'Gledališče Izmislek', 'status' => 'active', 'description' => 'Potrebuje **tri** ljudi.']);
        self::assertResponseStatusCodeSame(303);
        $show = $this->em()->getRepository(Show::class)->findOneBy([]);
        self::assertNotNull($show);
        self::assertFalse($show->isVisibleToEveryone(), 'A show stays with the crew until somebody shares it.');
        self::assertSame('sever', $show->getCrew()?->getSlug());
        $path = '/shows/'.$show->getId();

        $this->get($path.'/performances/new');
        $this->submit('performance', [
            'space' => $this->venue->getActiveSpaces()[0]->getId()->toRfc4122(),
            'startsOn' => '12. 3. 2026', 'endsOn' => '14.3.2026',
            'problems' => 'Dimer 4 je izpadel.', 'notes' => 'Dostava skozi zadnja vrata.',
        ]);
        $performance = $this->em()->getRepository(Performance::class)->findOneBy([]);
        self::assertNotNull($performance);
        self::assertResponseRedirects('/performances/'.$performance->getId(), 303);

        // On the show's page is the venue, on the venue's page the show.
        $page = $this->get($path);
        self::assertSelectorTextContains('.prose strong', 'tri');
        self::assertSame('Kino Šiška', $page->filter('#performances .row-title')->text());
        self::assertSame('12. 3. – 14. 3. 2026', $page->filter('#performances .row-side')->text());
        $page = $this->get('/venues/'.$this->venue->getId());
        self::assertSame('Hlapci', $page->filter('#shows .row-title')->text());
        self::assertStringContainsString('Dimer 4 je izpadel.', $page->filter('#shows .row-note')->text());

        $page = $this->client->click($page->filter('#shows .row-link')->link());
        self::assertStringContainsString('Dostava skozi zadnja vrata.', $page->filter('main')->text());
        self::assertCount(1, $page->filter('main a[href="/venues/'.$this->venue->getId().'"]'));
        self::assertCount(1, $page->filter('main a[href="'.$path.'#performances"]'));
    }

    public function testFromAVenueToANewShowAndItsPerformance(): void
    {
        $page = $this->get('/venues/'.$this->venue->getId().'/performances/new');
        self::assertSelectorTextContains('main', 'Ni še predstave');
        $this->client->click($page->filter('main a[href*="/shows/new"]')->link());
        $this->submit('show', ['title' => 'Hlapci']);
        $page = $this->client->followRedirect();

        self::assertSame($this->venue->getActiveSpaces()[0]->getId()->toRfc4122(), $page->filter('#performance_space option[selected]')->attr('value'));
        self::assertCount(0, $page->filter('.notice'));

        $page = $this->get('/venues/'.$this->venue->getId().'/performances/new');
        self::assertSame(['Hlapci'], $page->filter('main .row-title')->each(static fn ($node): string => $node->text()));
    }

    /** @param array<string, string> $values */
    #[TestWith([['startsOn' => '2026-03-12', 'endsOn' => '2026-03-11'], 'Zadnji dan ne more biti pred prvim.'])]
    #[TestWith([['startsOn' => '', 'endsOn' => '2026-03-11'], 'Vpiši dan.'])]
    #[TestWith([['startsOn' => '3/12/2026'], 'Vpiši dan kot 27. 12. 2026.'])]
    #[TestWith([['startsOn' => '2026-03-12', 'space' => ''], 'Izberi prizorišče.'])]
    public function testAnIncompletePerformanceIsRefused(array $values, string $message): void
    {
        $show = $this->show($this->editor, 'sever', false);
        $this->get('/shows/'.$show->getId().'/performances/new?venue='.$this->venue->getId());
        $page = $this->submit('performance', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, $page->filter('main')->text());
        self::assertSame(0, $this->rows('performance'));

        // The same for one that is there already.
        $show = $this->again($show);
        $venue = $this->em()->find(Venue::class, $this->venue->getId());
        self::assertNotNull($venue);
        $performance = $this->performance($show, $venue, '2026-03-10', '2026-03-13');
        $this->get('/performances/'.$performance->getId().'/edit');
        $this->submit('performance', $values);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('2026-03-10', $this->again($performance)->getStartsOn()?->format('Y-m-d'));
    }

    public function testATourIsEnteredInOneGo(): void
    {
        $show = $this->show($this->editor, 'sever', false);
        $path = '/shows/'.$show->getId().'/performances/new';
        $this->get($path.'?venue='.$this->venue->getId());
        $form = $this->client->getCrawler()->filter('form[name="performance"]')->form(['performance[startsOn]' => '2026-03-12']);
        $this->client->request('POST', $path, [...$form->getPhpValues(), 'save_and_add' => '1']);

        self::assertResponseRedirects($path, 303);
        self::assertSame(1, $this->rows('performance'));
    }

    public function testAPerformanceNamesTheSpaceWhenThereAreSeveral(): void
    {
        $studio = new Space($this->venue)->setName('Studio');
        $this->em()->persist($studio);
        $this->em()->flush();
        $show = $this->show($this->editor, 'sever', false);
        $this->performance($show, $studio);
        $this->em()->clear();

        self::assertStringContainsString('Studio', $this->get('/shows/'.$show->getId())->filter('#performances .row-detail')->text());
        self::assertStringContainsString('Studio', $this->get('/venues/'.$this->venue->getId())->filter('#shows .row-detail')->text());
        self::assertCount(1, $this->get('/shows/'.$show->getId().'/performances/new')->filter('#performance_space option:contains("Kino Šiška, Škofja Loka, Studio")'));
    }

    public function testFilesOnAShowAndOnAPerformance(): void
    {
        $show = $this->show($this->editor, 'sever', false);
        $performance = $this->performance($show, $this->venue);

        $this->get('/shows/'.$show->getId().'/files/new');
        self::assertCount(1, $this->client->getCrawler()->filter('#attachment_kind option[value="show_file"][selected]'));
        $this->submit('attachment', ['title' => 'Datoteka mize'], ['files' => [SampleFiles::upload('hlapci.show', "\x00\x01mq")]]);
        self::assertResponseRedirects('/shows/'.$show->getId().'#files', 303);

        $this->get('/performances/'.$performance->getId().'/files/new?kind=photo');
        $this->submit('attachment', ['title' => 'Oder ob postavitvi'], ['files' => [SampleFiles::upload('a.jpg', SampleFiles::photo())]]);
        self::assertResponseRedirects('/performances/'.$performance->getId().'#photos', 303);

        // The show gathers everything; the performance has its own.
        $page = $this->get('/shows/'.$show->getId());
        self::assertStringContainsString('Datoteka mize', $page->filter('#files')->text());
        self::assertStringContainsString('Oder ob postavitvi', $page->filter('#photos')->text());
        $page = $this->get('/performances/'.$performance->getId());
        self::assertStringNotContainsString('Datoteka mize', $page->filter('main')->text());
        self::assertStringContainsString('Oder ob postavitvi', $page->filter('#photos')->text());
        self::assertStringNotContainsString('Oder ob postavitvi', $this->get('/venues/'.$this->venue->getId())->filter('main')->text());

        // Uploaded in the wrong place: move it to the performance.
        $file = $this->em()->getRepository(Attachment::class)->findOneBy(['title' => 'Datoteka mize']);
        self::assertNotNull($file);
        $this->get('/files/'.$file->getId().'/edit');
        $this->submit('attachment', ['target' => $performance->getId()->toRfc4122()]);
        self::assertResponseStatusCodeSame(303);
        self::assertNotNull($this->again($file)->getPerformance());
        self::assertStringContainsString('Datoteka mize', $this->get('/performances/'.$performance->getId())->filter('#files')->text());
        self::assertStringContainsString('Kino Šiška, 12. 3. 2026', $this->get('/shows/'.$show->getId())->filter('#files')->text());
    }

    public function testContactsOfAShow(): void
    {
        $show = $this->show($this->editor, 'sever', false, 'Hlapci');
        $path = '/shows/'.$show->getId();

        $this->get($path.'/contacts/new');
        $this->submit('contact', ['name' => 'Rezka Izmišljena', 'role' => 'Režija']);
        self::assertResponseRedirects($path.'#contacts', 303);
        $page = $this->get($path);
        self::assertStringContainsString('Režija', $page->filter('#contacts')->text());

        $page = $this->client->click($page->filter('#contacts .row-title')->link());
        self::assertSame(['Hlapci'], $page->filter('main .row-title')->each(static fn ($node): string => $node->text()));
        $this->client->click($page->filter('a[href$="/export"]')->link());
        self::assertStringContainsString('"show": "Hlapci"', (string) $this->client->getResponse()->getContent());

        // The same person once more is refused; removing them keeps the contact.
        $contact = $this->em()->getRepository(\App\Entity\Contact::class)->findOneBy([]);
        self::assertNotNull($contact);
        $this->get($path.'/contacts/add');
        $page = $this->submit('contact_link', ['contact' => $contact->getId()->toRfc4122()]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Ta kontakt je že pri predstavi.', $page->filter('main')->text());

        $page = $this->client->click($this->get($path)->filter('#contacts a[href$="/edit"]')->link());
        $this->client->submit($page->filter('form[action$="/remove"]')->form());
        self::assertResponseRedirects($path.'#contacts', 303);
        self::assertSame([0, 1], [$this->rows('show_contact'), $this->rows('contact')]);
    }

    /** What played at a venue is still worth knowing after the show is over. */
    public function testAnArchivedShowStaysInTheHistoryAndCanBeFound(): void
    {
        $show = $this->show($this->editor, 'sever', false, 'Hlapci');
        $performance = $this->performance($show, $this->venue);
        $page = $this->get('/shows/'.$show->getId());
        $this->client->submit($page->filter('form[action$="/archive"]')->form());
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.notice', 'arhivirana');
        self::assertCount(0, $page->filter('a[href$="/performances/new"], a[href$="/files/new"], a[href$="/contacts/new"]'));

        self::assertStringNotContainsString('Hlapci', $this->get('/shows')->filter('main')->text());
        self::assertStringContainsString('Hlapci', $this->get('/shows?archived=1')->filter('main')->text());
        self::assertStringContainsString('Hlapci', $this->get('/venues/'.$this->venue->getId())->filter('#shows')->text());
        self::assertStringContainsString('V arhivu', $this->get('/search?q=hlapci')->filter('main')->text());
        $this->get('/performances/'.$performance->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href$="/files/new"]');
    }

    /** What is still to come leads, soonest first. */
    public function testWhatIsStillToComeStandsApart(): void
    {
        $show = $this->show($this->editor, 'sever', false, 'Hlapci');
        foreach (['2021-03-12', '2091-03-12', '2091-01-05'] as $day) {
            $this->performance($show, $this->venue, $day);
        }
        $this->show($this->editor, 'sever', false, 'Brez datumov');

        $page = $this->get('/shows/'.$show->getId());
        self::assertSame(['5. 1.', '12. 3.'], $page->filter('#performances .agenda b')->each(static fn ($day): string => $day->text()));
        self::assertSame(['12. 3. 2021'], $page->filter('#performances .dated .row-side')->each(static fn ($day): string => $day->text()));
        self::assertCount(2, $this->get('/venues/'.$this->venue->getId())->filter('#shows .agenda li'));

        $notes = $this->get('/shows')->filter('.row-note');
        self::assertSame(['Naslednjič 5. 1. 2091, Kino Šiška, Škofja Loka'], $notes->each(static fn ($note): string => $note->text()));
    }

    /** One place says what is missing. Whoever may add it gets a link, everybody else only the name. */
    public function testWhatNobodyHasWrittenDownYet(): void
    {
        $show = $this->show($this->editor, 'sever', true, 'Hlapci');
        $page = $this->get('/shows/'.$show->getId());
        self::assertCount(0, $page->filter('#performances, #contacts, #files, #photos, .jump-nav'));
        self::assertSame(
            ['/performances/new', '/performances/bulk', '/contacts/new', '/files/new', '/files/new?kind=photo'],
            $page->filter('.missing a:not([hidden])')->each(static fn ($link): string => substr((string) $link->attr('href'), \strlen('/shows/'.$show->getId()))),
        );

        $this->client->getCookieJar()->clear();
        $this->signIn($this->user('gal'));
        $missing = $this->get('/shows/'.$show->getId())->filter('.missing');
        self::assertSame('Izvedbe', $missing->filter('.empty')->text());
        self::assertCount(3, $missing->filter('a:not([hidden])'), 'Contacts, files and photos of their own.');
    }

    public function testAnArchivedPerformanceIsOutOfTheWay(): void
    {
        $show = $this->show($this->editor, 'sever', false, 'Hlapci');
        $performance = $this->performance($show, $this->venue);
        $file = $this->attachment($performance, $this->editor, 'sever', false, 'Posnetek vaje');
        $page = $this->get('/performances/'.$performance->getId());
        $this->client->submit($page->filter('form[action$="/archive"]')->form());

        foreach (['/shows/'.$show->getId(), '/venues/'.$this->venue->getId()] as $path) {
            self::assertStringNotContainsString($path === '/shows/'.$show->getId() ? 'Kino Šiška' : 'Hlapci', $this->get($path)->filter('main')->text());
        }
        self::assertStringNotContainsString('Posnetek vaje', $this->get('/shows/'.$show->getId())->filter('main')->text());
        $page = $this->get('/shows/'.$show->getId().'/archived');
        self::assertStringContainsString('Kino Šiška, 12. 3. 2026', $page->filter('main')->text());
        $this->client->submit($page->filter('form[action$="/restore"]')->form());
        self::assertFalse($this->again($performance)->isArchived());
        self::assertNotNull($file->getPerformance());
    }
}
