<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\EquipmentItem;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Equipment\EquipmentTable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Equipment to a spreadsheet and back. */
final class EquipmentTableTest extends AppTestCase
{
    private User $editor;
    private Venue $venue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->venue = $this->venue($this->editor, 'sever', true);
    }

    public function testATableThatComesBackUnchangedChangesNothing(): void
    {
        $this->venue->addSpace($studio = new Space($this->venue, 'Studio'));
        $this->em()->persist($studio);
        $this->equipment($this->venue)->setSpace($studio)->setCondition(EquipmentCondition::Worn)->setLocation('skladišče OŠ')->setRemarks("-10 % moči; \"Dve\" manjkata.\n\n=2+2");
        $this->equipment($this->venue, "'+48 V razdelilnik")->setKind(null)->setQuantity(0)->setManufacturer('@home');
        $this->em()->flush();
        $this->signIn($this->editor);

        $table = $this->export();
        self::assertSame('attachment; filename=gledalisce-primer-oprema.csv', $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith("\xEF\xBB\xBFKategorija;Vrsta;Proizvajalec;Model;Količina;Prostor;", $table);
        self::assertStringContainsString(";\"skladišče OŠ\";Obrabljeno;\"'-10 % moči; \"\"Dve\"\" manjkata.\n\n=2+2\";", $table);
        self::assertStringContainsString("'@home;\"''+48 V razdelilnik\";0;", $table);

        $page = $this->upload($table);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('.changes li, .import-problems li'));
        self::assertStringContainsString('ničesar novega', $page->filter('main')->text());

        // Somebody else's spreadsheet is in English, and the same table still fits.
        $this->get('/account');
        $this->editor = $this->again($this->editor);
        $this->editor->setLocale('en');
        $this->em()->flush();
        $this->signIn($this->editor);
        self::assertStringContainsString('brings nothing new', $this->upload($table)->filter('main')->text());
        self::assertStringStartsWith("\xEF\xBB\xBFCategory;Type;", $this->export());
    }

    public function testChangesAndNewRowsAreSavedAsTicked(): void
    {
        $spot = $this->equipment($this->venue);
        $this->equipment($this->venue, 'Stara luč');
        $this->em()->flush();
        $this->signIn($this->editor);

        $page = $this->upload("Oznaka CUG;Model;Količina;Opombe;Kategorija;Barva\n{$spot->getId()};Source Four 36°;14;;;rdeča\n;SM58;4,0;Brez stojal;Mikrofoni;\n;DI škatla;;;;\n");
        self::assertSame(['Model (ETC Source Four 26°)', 'Količina (ETC Source Four 26°)'], $page->filter('.changes')->eq(0)->filter('label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertCount(2, $page->filter('.changes')->eq(1)->children('li'));
        self::assertStringContainsString('Mikrofoni', $page->filter('.changes')->eq(1)->text());
        self::assertStringContainsString('Barva', $page->filter('.hint')->text());
        self::assertCount(4, $page->filter('.changes input:checked'));
        self::assertSame(2, $this->rows('equipment_item'), 'Looking saves nothing.');

        $this->save($page, static fn (array $keys): array => array_values(array_filter($keys, static fn (string $key): bool => !str_ends_with($key, ':model') && 'equipment:row-4' !== $key)));
        self::assertResponseRedirects('/venues/'.$this->venue->getId().'#equipment');
        self::assertStringContainsString('Shranjeni sta 2 spremembi.', $this->client->followRedirect()->filter('main, .flash')->text());

        self::assertSame(['SM58', 'Source Four 26°', 'Stara luč'], $this->column('SELECT model FROM equipment_item ORDER BY model'));
        $new = $this->em()->getRepository(EquipmentItem::class)->findOneBy(['model' => 'SM58']);
        self::assertSame([4, EquipmentKind::SoundMicrophone, 'Brez stojal'], [$new?->getQuantity(), $new?->getKind(), $new?->getRemarks()]);
        self::assertSame(1, $this->rows('equipment_item', "model = 'Source Four 26°' AND quantity = 14"));
        self::assertSame(1, $this->rows('activity_entry', "action = 'created' AND subject_type = 'EquipmentItem' AND subject_label LIKE '%SM58%' AND actor_id IS NOT NULL"));
    }

    public function testATableSentTwiceAddsNothingTwice(): void
    {
        $this->signIn($this->editor);
        $page = $this->upload("Model;Količina\nSM58;4\n");
        $this->save($page);
        self::assertResponseRedirects();

        $this->save($page);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'medtem spremenila');
        self::assertSame(1, $this->rows('equipment_item'));
    }

    public function testNothingIsSavedOverWhatSomebodyElseChanged(): void
    {
        $spot = $this->equipment($this->venue);
        $this->em()->flush();
        $this->signIn($this->editor);
        $page = $this->upload("Oznaka CUG;Model;Količina\n{$spot->getId()};Source Four 26°;14\n");
        $this->db()->executeStatement('UPDATE equipment_item SET quantity = 11');

        $this->save($page);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(1, $this->rows('equipment_item', 'quantity = 11'));
        self::assertStringContainsString('11', $this->client->getCrawler()->filter('.changes')->text());

        $this->save($this->client->getCrawler());
        self::assertResponseRedirects();
        self::assertSame(1, $this->rows('equipment_item', 'quantity = 14'));
    }

    public function testRowsThatDoNotFitAreNamedAndTheOthersStay(): void
    {
        $gone = $this->equipment($this->venue, 'Odpisana');
        $gone->archive(new \DateTimeImmutable());
        $spot = $this->equipment($this->venue);
        $elsewhere = $this->equipment($this->venue($this->editor, 'sever', true, 'Druga dvorana'));
        $this->em()->flush();
        $this->signIn($this->editor);

        $page = $this->upload(implode("\n", [
            'Model;Količina;Kategorija;Stanje;Oznaka CUG',
            ';4;;;',
            'A;veliko;;;',
            'B;-1;;;',
            'C;1;Topovi;;',
            'D;1;;Zanič;',
            'E;1;;;'.$gone->getId(),
            'Source Four 26°;12;;;'.$spot->getId(),
            '',
            'Source Four 26°;13;;;'.$spot->getId(),
            str_repeat('F', 161).';1;;;',
            'G;200000;;;',
            'Iz druge dvorane;1;;;'.$elsewhere->getId(),
        ]));
        self::assertSame([2, 3, 4, 5, 6, 7, 10, 11, 12], $page->filter('.import-problems li')->each(static fn (Crawler $problem): int => (int) $problem->text()));
        self::assertStringContainsString('vrednosti Topovi ni med možnostmi', $page->filter('.import-problems')->text());
        // The item of another venue isn't touched: here it is a new one.
        self::assertSame(['equipment:row-13'], $page->filter('.changes input')->each(static fn (Crawler $box): string => (string) $box->attr('value')));
    }

    /** @return iterable<string, array{string}> */
    public static function spreadsheets(): iterable
    {
        $table = "Kategorija;Model;Količina;Kje je\r\nLučne mize;Čudež ŠŽ;3;OŠ\r\n";
        yield 'UTF-8' => [$table];
        yield 'with a byte order mark' => ["\xEF\xBB\xBF".$table];
        yield 'an old Mac' => [str_replace("\r\n", "\r", $table)];
        yield 'commas' => [str_replace(';', ',', $table)];
        yield 'tabs in UTF-16, which Excel calls Unicode text' => ["\xFF\xFE".mb_convert_encoding(str_replace(';', "\t", $table), 'UTF-16LE', 'UTF-8')];
        yield 'Excel on a Slovenian Windows' => [(string) \UConverter::transcode($table, 'windows-1250', 'UTF-8')];
        yield 'names in English' => ["Category,Model,Quantity,Where it is\nLighting consoles,Čudež ŠŽ,3.0,OŠ\n"];
    }

    #[DataProvider('spreadsheets')]
    public function testReadsWhatSpreadsheetsWrite(string $table): void
    {
        $this->signIn($this->editor);
        $this->save($this->upload($table));
        self::assertResponseRedirects();
        self::assertSame(1, $this->rows('equipment_item', "model = 'Čudež ŠŽ' AND quantity = 3 AND kind = 'light_console' AND location = 'OŠ'"));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unusable(): iterable
    {
        yield 'a workbook' => ["PK\x03\x04 xl/workbook.xml", 'Shrani kot'];
        yield 'an old workbook' => ["\xD0\xCF\x11\xE0\xA1\xB1", 'Shrani kot'];
        yield 'no headings' => ["SM58;4\nSM57;2\n", 'stolpca Model'];
        yield 'only headings' => ["Model;Količina\n\n", 'samo prva vrstica'];
        yield 'half a character' => ["\xEF\xBB\xBFModel\nA\xC5\n", 'poškodovana'];
        yield 'too many rows' => ["Model\n".str_repeat("A\n", EquipmentTable::MAX_ROWS + 1), '2000'];
    }

    #[DataProvider('unusable')]
    public function testSaysWhyATableCannotBeUsed(string $table, string $reason): void
    {
        $this->signIn($this->editor);
        $page = $this->upload($table);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($reason, $page->filter('form[name="equipment_table"]')->text());
    }

    public function testOnlyEditorsImportAndNobodyFindsAPrivateTable(): void
    {
        $this->equipment($this->venue);
        $private = $this->venue($this->editor, 'sever', false, 'Skrita dvorana');
        $this->em()->flush();
        $this->signIn($this->user('tine', ['jug' => CrewRole::Editor]));

        self::assertStringContainsString('Source Four 26°', $this->export());
        self::assertCount(0, $this->get('/venues/'.$this->venue->getId())->filter('a[href$="/equipment/import"]'));
        $this->get('/venues/'.$this->venue->getId().'/equipment/import');
        self::assertResponseStatusCodeSame(403);
        $this->get('/venues/'.$private->getId().'/equipment.csv');
        self::assertResponseStatusCodeSame(404);
    }

    public function testEveryNameLeadsBackToItself(): void
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $table = self::getContainer()->get(EquipmentTable::class);
        foreach (['sl', 'en'] as $locale) {
            foreach (EquipmentKind::cases() as $kind) {
                $rows = $table->read("Model;Kategorija\nA;".$translator->trans($kind->label(), locale: $locale), $this->venue, []);
                self::assertSame($kind, $rows->records[0]->kind ?? null);
            }
            foreach (EquipmentCondition::cases() as $condition) {
                $rows = $table->read("Model;Stanje\nA;".$translator->trans('equipment.condition_'.$condition->value, locale: $locale), $this->venue, []);
                self::assertSame($condition, $rows->records[0]->condition ?? null);
            }
        }
    }

    private function export(): string
    {
        $this->client->request('GET', '/venues/'.$this->venue->getId().'/equipment.csv');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8');

        return (string) $this->client->getResponse()->getContent();
    }

    private function upload(string $table): Crawler
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'table');
        file_put_contents($path, $table);
        $this->get('/venues/'.$this->venue->getId().'/equipment/import');

        return $this->submit('equipment_table', [], ['file' => new UploadedFile($path, 'oprema.csv', test: true)]);
    }

    /** @param ?\Closure(list<string>): list<string> $choose */
    private function save(Crawler $page, ?\Closure $choose = null): void
    {
        $form = $page->filter('form[action$="/equipment/import/save"]')->form();
        /** @var array{keys: list<string>} $values */
        $values = $form->getPhpValues();
        if (null !== $choose) {
            $values['keys'] = $choose($values['keys']);
        }
        $this->client->request('POST', $form->getUri(), $values);
    }
}
