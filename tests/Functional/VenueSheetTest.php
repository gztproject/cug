<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Answer;
use App\Enum\AttachmentKind;
use App\Enum\CrewRole;
use App\Enum\EquipmentCondition;
use App\Enum\PerformanceStatus;
use App\Tests\Support\SampleFiles;
use Symfony\Component\DomCrawler\Crawler;

/** The venue on paper, and one performance at it. */
final class VenueSheetTest extends AppTestCase
{
    private const string EVERYTHING = '?chosen=1&parts[]=contacts&parts[]=equipment&parts[]=patches&parts[]=photos';

    private User $editor;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true);
        $this->contact($this->editor, 'sever', false, $this->venue);
        $this->equipment($this->venue)->setLocation('cug 2')->setCondition(EquipmentCondition::Worn)->setRemarks('Manjka okvir.');
        $this->equipment($this->venue, 'Stara luč')->setKind(null);
        $this->patch($this->venue, $this->editor, 'sever', false);
        $this->attachment($this->venue, $this->editor, 'sever', false, 'Avla', SampleFiles::upload('a.jpg', SampleFiles::photo()))->setKind(AttachmentKind::Photo);
        $this->performance($this->show($this->editor, 'sever', false), $this->venue);
        $this->em()->flush();
    }

    public function testHasWhatIsUsuallyNeeded(): void
    {
        $this->signIn($this->editor);
        $sheet = $this->sheet();

        self::assertSame(['Kontakti', 'Oder', 'Oprema'], $sheet->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertStringContainsString('+386 40 000 111', $sheet->text());
        self::assertSame('12 ETC Source Four 26° Profilni reflektorji cug 2 Obrabljeno. Manjka okvir.', $sheet->filter('.sheet-equipment tbody')->eq(0)->filter('tr')->eq(1)->text());
        self::assertStringContainsString('Še nerazvrščeno', $sheet->filter('.sheet-equipment tbody')->eq(1)->text());
        self::assertStringContainsString('http://localhost/venues/'.$this->venue->getId(), $sheet->filter('footer')->text());
        self::assertStringNotContainsString('Izmišljena predstava', $sheet->text());
    }

    public function testHasOnlyWhatIsTicked(): void
    {
        $this->signIn($this->editor);

        self::assertSame(['Kontakti', 'Oder', 'Oprema', 'Hišni rig', 'Fotografije'], $this->sheet(self::EVERYTHING)->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(4, $this->client->getCrawler()->filter('.sheet .heads tbody tr'));
        self::assertCount(4, $this->client->getCrawler()->filter('.sheet-tools input:checked'));

        self::assertSame(['Oder'], $this->sheet('?chosen=1')->filter('h2')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(0, $this->client->getCrawler()->filter('.sheet-tools input:checked'));
    }

    public function testNobodyFindsOnItWhatTheyMayNotSee(): void
    {
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        self::assertSame(['Oder', 'Oprema'], $this->sheet(self::EVERYTHING)->filter('h2')->each(static fn (Crawler $title): string => $title->text()));

        $private = $this->venue($this->again($this->editor), 'sever', false, 'Skrita dvorana');
        $this->get('/venues/'.$private->getId().'/sheet');
        self::assertResponseStatusCodeSame(404);
    }

    /** What somebody needs on the day, on one sheet. */
    public function testTheSheetOfAPerformance(): void
    {
        $this->crew('sever')->setCalendarEnabled(true);
        $show = $this->show($this->editor, 'sever', true, 'Nevihta');
        $this->performance($show, $this->venue, '2030-03-14', null, 'Dimer 4 je izpadel.');
        $performance = $this->performance($show, $this->venue, '2031-03-14');
        $performance->setCallTime(new \DateTimeImmutable('1970-01-01 14:00'))->setStartTime(new \DateTimeImmutable('1970-01-01 19:30'))->setNotes('Parkirišče je za hišo.')->setStatus(PerformanceStatus::Option);
        $this->assignment($performance, $this->editor, 'Lučni pult');
        $this->assignment($performance, $this->user('vida', ['sever' => CrewRole::Viewer]), null, Answer::Asked);
        $this->assignment($performance, $this->user('jan', ['sever' => CrewRole::Viewer]), null, Answer::Declined);
        $outside = $this->contact($this->editor, 'sever', false, null, 'Jože Zunanji')->setWorksWithCrew(true);
        $this->assignment($performance, $outside, 'Sledilec');
        $path = '/performances/'.$performance->getId().'/sheet';
        $titles = static fn (Crawler $sheet): array => $sheet->filter('h2')->each(static fn (Crawler $title): string => $title->text());

        $this->signIn($this->editor);
        $page = $this->get($path);
        self::assertResponseIsSuccessful();
        $sheet = $page->filter('.sheet');
        self::assertSame('Nevihta, Gledališče Izmislek', $sheet->filter('h1')->text());
        self::assertSame('14. 3. 2031, petek Opcija', $sheet->filter('.sheet-day')->text());
        self::assertSame(['Zbor ekipe 14:00', 'Začetek 19:30'], $sheet->filter('.sheet-times div')->each(static fn (Crawler $time): string => $time->text()));
        self::assertSame(['Kdo dela', 'Zapiski', 'Zadnjič tukaj', 'Gledališče Primer', 'Kontakti', 'Oder'], $titles($sheet), 'The house\'s equipment is one tick away.');
        self::assertSame(['Jože Zunanji Sledilec +386 40 000 111', 'Nina Lučni pult', 'Vida Čaka na odgovor'], $sheet->filter('section')->first()->filter('tr')->each(static fn (Crawler $row): string => $row->text()), 'Without whoever can\'t come.');
        self::assertStringContainsString('14. 3. 2030, Nevihta Dimer 4 je izpadel.', $sheet->text());
        self::assertStringContainsString('http://localhost/performances/'.$performance->getId(), $sheet->filter('footer')->text());
        self::assertSame(['people', 'contacts'], $page->filter('.sheet-tools input:checked')->each(static fn (Crawler $box): string => (string) $box->attr('value')));
        self::assertSame($path, $this->get('/performances/'.$performance->getId())->filter('.reach-row a[href$="/sheet"]')->attr('href'));

        self::assertSame(['Zapiski', 'Zadnjič tukaj', 'Gledališče Primer', 'Oder', 'Oprema'], $titles($this->get($path.'?chosen=1&parts[]=equipment')->filter('.sheet')));

        // Who works is for the crew alone, also on a show that everybody sees.
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));
        $page = $this->get($path.'?chosen=1&parts[]=people&parts[]=contacts');
        self::assertSame(['Zapiski', 'Zadnjič tukaj', 'Gledališče Primer', 'Oder'], $titles($page->filter('.sheet')));
        self::assertCount(0, $page->filter('.sheet-tools input[value=people]'));
        self::assertStringNotContainsString('Vida', $page->text());

        // Asking for one again empties what is held, so the venue is fetched after it.
        $editor = $this->again($this->editor);
        $venue = $this->em()->find(Venue::class, $this->venue->getId());
        self::assertNotNull($venue);
        $hidden = $this->performance($this->show($editor, 'sever', false, 'Skrita'), $venue, '2031-04-01');
        $this->get('/performances/'.$hidden->getId().'/sheet');
        self::assertResponseStatusCodeSame(404);
    }

    private function sheet(string $query = ''): Crawler
    {
        $page = $this->get('/venues/'.$this->venue->getId().'/sheet'.$query);
        self::assertResponseIsSuccessful();

        return $page->filter('.sheet');
    }
}
