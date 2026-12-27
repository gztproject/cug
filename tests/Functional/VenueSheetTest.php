<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Entity\Venue;
use App\Enum\AttachmentKind;
use App\Enum\CrewRole;
use App\Enum\EquipmentCondition;
use App\Tests\Support\SampleFiles;
use Symfony\Component\DomCrawler\Crawler;

/** The venue on paper. */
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

    private function sheet(string $query = ''): Crawler
    {
        $page = $this->get('/venues/'.$this->venue->getId().'/sheet'.$query);
        self::assertResponseIsSuccessful();

        return $page->filter('.sheet');
    }
}
