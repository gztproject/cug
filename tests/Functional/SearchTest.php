<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\ContactLink;
use App\Entity\User;
use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use Symfony\Component\DomCrawler\Crawler;

/** What the page of results finds besides names, and how it says why. Who sees which record is in VisibilityTest. */
final class SearchTest extends AppTestCase
{
    private User $nina;
    private User $tine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nina = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->tine = $this->user('tine', ['jug' => CrewRole::Editor]);
    }

    public function testSaysWhyAResultIsThere(): void
    {
        $this->venue($this->nina, 'sever', true, 'Avditorij')
            ->setAccess("Vhod je z dvorišča.\nKljuč ima hišnik Škrjanec, ki ga ob nedeljah ni, zato se je treba dogovoriti vsaj teden prej in ga poklicati.");
        $this->venue($this->nina, 'sever', true, 'Dvorana Škrjanec');
        $this->em()->flush();
        $this->signIn($this->nina);

        $page = $this->get('/search?q=skrjanec');
        self::assertSame(['Avditorij', 'Dvorana Škrjanec'], $this->titles($page));
        self::assertSame(['Dostop in razkladanje: Vhod je z dvorišča. Ključ ima hišnik Škrjanec, ki ga ob nedeljah ni, zato se je treba …'], $this->reasons($page), 'A name that says it needs no more.');
        self::assertSame('Škrjanec', $page->filter('main mark')->text());

        // Every word is looked at: the town is on the row, the key isn't.
        self::assertSame(['Dostop in razkladanje: Vhod je z dvorišča. Ključ ima hišnik Škrjanec, ki ga ob nedeljah ni, …'], $this->reasons($this->get('/search?q=loka+kljuc')));
        self::assertCount(0, $this->get('/search/suggestions?q=skrjanec')->filter('mark'), 'The list under the field stays short.');
    }

    /** "The house technician in Škofja Loka" is whom people look for, more often than a name. */
    public function testFindsPeopleByWhatTheyAreSomewhere(): void
    {
        $venue = $this->venue($this->nina, 'sever', true, 'Avditorij');
        $this->contact($this->nina, 'sever', true, $venue, 'Marko Izmišljen');
        $show = $this->show($this->nina, 'sever', false, 'Nevihta');
        $this->contact($this->nina, 'sever', true, $show, 'Petra Druga');
        $hidden = $this->venue($this->tine, 'jug', false, 'Skrita dvorana');
        $elsewhere = $this->contact($this->nina, 'sever', true, null, 'Simon Tretji');
        $this->em()->persist(ContactLink::between($hidden, $elsewhere)->setRole('Hišni mojster'));
        $this->em()->flush();

        $this->signIn($this->nina);
        $page = $this->get('/search?q=hisni');
        self::assertSame(['Marko Izmišljen', 'Petra Druga'], $this->titles($page), 'Not by what somebody is at a venue that this person doesn\'t see.');
        self::assertSame(['Vloga: Hišni tehnik, Avditorij', 'Vloga: Hišni tehnik, Nevihta'], $this->reasons($page));
        self::assertSame(['Marko Izmišljen'], $this->titles($this->get('/search?q=tehnik+avditorij')), 'The place narrows it.');

        // Everybody sees these contacts, and each only with the places that they see themselves.
        $this->signIn($this->tine);
        $page = $this->get('/search?q=hisni');
        self::assertSame(['Marko Izmišljen', 'Simon Tretji'], $this->titles($page));
        self::assertSame(['Vloga: Hišni tehnik, Avditorij', 'Vloga: Hišni mojster, Skrita dvorana'], $this->reasons($page));
    }

    public function testFindsFiles(): void
    {
        $venue = $this->venue($this->nina, 'sever', true, 'Avditorij');
        $this->attachment($venue, $this->nina, 'sever', true, 'Tloris odra', SampleFiles::upload('avditorij-2031.pdf', SampleFiles::pdf()));
        $show = $this->show($this->nina, 'sever', false, 'Nevihta');
        $this->attachment($show, $this->nina, 'sever', true, 'Tehnični rider');
        $this->attachment($this->performance($show, $venue, '2031-03-14'), $this->nina, 'sever', false, 'Tloris postavitve');
        $this->attachment($venue, $this->nina, 'sever', true, 'Tloris kleti')->archive(new \DateTimeImmutable());
        $this->em()->flush();

        $this->signIn($this->nina);
        $page = $this->get('/search?q=tloris');
        self::assertSame(['Datoteke'], $page->filter('main h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame(['Tloris odra', 'Tloris postavitve'], $this->titles($page));
        self::assertSame(['Avditorij', 'Avditorij, Nevihta'], $page->filter('main .row-detail')->each(static fn (Crawler $one): string => $one->text()));
        self::assertStringEndsWith('/files/'.$this->column('SELECT id FROM attachment WHERE title = \'Tloris odra\'')[0], (string) $page->filter('main .row-link')->first()->attr('href'));
        // By the name of the file as it was uploaded, by what kind it is, and by where it hangs.
        self::assertSame(['Ime datoteke: avditorij-2031.pdf'], $this->reasons($this->get('/search?q=avditorij-2031')));
        self::assertSame(['Tehnični rider', 'Tloris postavitve'], $this->titles($this->get('/search?q=nacrt+nevihta')), 'Also on a date of that show.');
        self::assertSame(['Tloris odra', 'Tloris postavitve'], $this->get('/search/suggestions?q=tlor')->filter('[role=group] a > span:first-child')->each(static fn (Crawler $one): string => $one->text()));

        // A file that everybody may see is still only found where its show is.
        $this->signIn($this->tine);
        self::assertSame(['Tloris odra'], $this->titles($this->get('/search?q=tloris')));
        self::assertSame([], $this->titles($this->get('/search?q=rider')));
    }

    public function testFindsWhatWasWrittenAboutADate(): void
    {
        $venue = $this->venue($this->nina, 'sever', true, 'Avditorij');
        $show = $this->show($this->nina, 'sever', true, 'Nevihta');
        $this->performance($show, $venue, '2030-03-14', null, 'Dimer 4 je izpadel sredi predstave.');
        $this->performance($show, $venue, '2031-03-14')->setNotes('Parkirišče je za hišo.');
        $this->performance($show, $this->venue($this->nina, 'sever', true, 'Mala dvorana'), '2031-04-14', null, 'Dimerja ni bilo.');
        $this->performance($show, $venue, '2029-03-14', null, 'Dimer je bil v redu.')->archive(new \DateTimeImmutable());
        $private = $this->show($this->nina, 'sever', false, 'Skrita');
        $this->performance($private, $venue, '2031-05-14', null, 'Dimer 7 je brnel.');
        $this->em()->flush();

        $this->signIn($this->tine);
        $page = $this->get('/search?q=dimer');
        self::assertSame(['Izvedbe'], $page->filter('main h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertSame(['14. 4. 2031', '14. 3. 2030'], $page->filter('main .row-side')->each(static fn (Crawler $one): string => $one->text()), 'The latest first, and not what belongs to a show that this person doesn\'t see.');
        self::assertSame(['Kaj je šlo narobe: Dimerja ni bilo.', 'Kaj je šlo narobe: Dimer 4 je izpadel sredi predstave.'], $this->reasons($page));
        self::assertSame(['14. 3. 2030'], $this->get('/search?q=dimer+avditorij')->filter('main .row-side')->each(static fn (Crawler $one): string => $one->text()), 'The venue narrows it.');
        self::assertSame(['Zapiski: Parkirišče je za hišo.'], $this->reasons($this->get('/search?q=parkirisce')));
        // The show and the venue have results of their own, and their dates would bury them.
        self::assertSame(['Predstave'], $this->get('/search?q=nevihta')->filter('main h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(0, $this->get('/search/suggestions?q=dimer')->filter('[role=option]'), 'Not while typing.');

        $this->signIn($this->nina);
        self::assertCount(3, $this->get('/search?q=dimer')->filter('main .rows li'));
    }

    /** @return list<string> */
    private function titles(Crawler $page): array
    {
        return $page->filter('main .row-title')->each(static fn (Crawler $one): string => $one->text());
    }

    /** @return list<string> */
    private function reasons(Crawler $page): array
    {
        return $page->filter('main .row-why')->each(static fn (Crawler $one): string => $one->text());
    }
}
