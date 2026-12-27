<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Equipment;

use App\Entity\EquipmentItem;
use App\Entity\Venue;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Exchange\EquipmentRecord;
use App\Exchange\Fields;
use App\Exchange\InvalidExchangeFile;
use App\Exchange\SimilarVenues;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A venue's equipment as a CSV file for a spreadsheet, and back. The column headings and the names of kinds and
 * conditions are the ones on the page, so nobody has to learn others. Both languages are read.
 */
final readonly class EquipmentTable
{
    public const int MAX_BYTES = 1_000_000;
    public const int MAX_ROWS = 2000;

    /** What each column is called. */
    private const array COLUMNS = [
        'kind' => 'equipment.kind',
        'category' => 'equipment.category',
        'manufacturer' => 'equipment.manufacturer',
        'model' => 'equipment.model',
        'quantity' => 'equipment.quantity',
        'space' => 'equipment.space',
        'location' => 'equipment.location',
        'condition' => 'equipment.condition',
        'remarks' => 'equipment.remarks',
        'id' => 'equipment.table_id',
    ];

    /** Spreadsheets take a cell that begins like this for a formula and would run it. */
    private const string FORMULA = '[=+\-@\t\r\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]';

    /** @param list<string> $locales */
    public function __construct(
        private TranslatorInterface $translator,
        #[Autowire('%kernel.enabled_locales%')]
        private array $locales,
    ) {
    }

    /** @param list<EquipmentItem> $items */
    public function write(Venue $venue, array $items): string
    {
        $columns = self::COLUMNS;
        if (!$venue->hasSeveralSpaces()) {
            unset($columns['space']);
        }
        $rows = [array_map($this->translator->trans(...), array_values($columns))];
        foreach (EquipmentTree::of($items)->items() as $item) {
            $rows[] = array_map(static fn (string $value): string => (string) preg_replace("/^(?='*".self::FORMULA.')/u', "'", $value), array_values(array_intersect_key([
                'kind' => null === $item->getKind() ? '' : $this->translator->trans($item->getKind()->label()),
                'category' => $item->getCategory() ?? '',
                'manufacturer' => $item->getManufacturer() ?? '',
                'model' => $item->getModel(),
                'quantity' => (string) $item->getQuantity(),
                'space' => $item->getSpace()?->getName() ?? '',
                'location' => $item->getLocation() ?? '',
                'condition' => EquipmentCondition::Unknown === $item->getCondition() ? '' : $this->translator->trans(self::conditionLabel($item->getCondition())),
                'remarks' => $item->getRemarks() ?? '',
                'id' => $item->getId()->toRfc4122(),
            ], $columns)));
        }

        $file = self::file();
        // Excel only recognises UTF-8 with this in front, and a semicolon where a comma is for decimals.
        fwrite($file, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($file, $row, ';', '"', '', "\r\n");
        }

        return (string) stream_get_contents($file, offset: 0);
    }

    /**
     * @param list<EquipmentItem> $items all of the venue's, also archived
     *
     * @throws InvalidExchangeFile
     */
    public function read(string $content, Venue $venue, array $items): EquipmentRows
    {
        [$columns, $ignored, $rows] = $this->rows(self::toUtf8($content));
        $spaces = [];
        foreach ($venue->getActiveSpaces() as $space) {
            $spaces[SimilarVenues::plain($space->getName())] ??= $space;
        }
        $archived = [];
        foreach ($items as $item) {
            $archived[$item->getId()->toRfc4122()] = $item->isArchived();
        }
        $kinds = $this->names(EquipmentKind::cases(), static fn (EquipmentKind $kind): string => $kind->label());
        $conditions = $this->names(EquipmentCondition::cases(), self::conditionLabel(...));

        $records = [];
        $problems = [];
        $seen = [];
        foreach ($rows as $number => $cells) {
            $values = [];
            foreach ($columns as $index => $column) {
                $values[$column] = preg_replace("/^'(?='*".self::FORMULA.')/u', '', mb_trim($cells[$index] ?? ''));
            }
            $quantity = $values['quantity'] ?? '';
            // Some programs write whole numbers with decimals.
            $values['quantity'] = '' === $quantity ? null : (1 === preg_match('/^(\d{1,9})(?:[.,]0{1,2})?$/D', $quantity, $match) ? (int) $match[1] : $quantity);

            $row = new Fields($values, $number);
            $id = strtolower((string) ($values['id'] ?? ''));
            // From the table of another venue, or a number somebody made up: that is a new item here.
            $isOurs = isset($archived[$id]);
            if ($isOurs && $archived[$id]) {
                $row->complain(self::COLUMNS['id'], 'archived_item');
            } elseif ($isOurs && isset($seen[$id])) {
                $row->complain(self::COLUMNS['id'], 'repeated_row');
            }
            $seen[$id] = true;

            $record = new EquipmentRecord(
                $isOurs ? $id : 'row-'.$number,
                self::oneOf($row, 'space', $values, $spaces)?->getId()->toRfc4122(),
                self::oneOf($row, 'kind', $values, $kinds),
                $row->text('category', self::COLUMNS['category'], 80),
                $row->text('manufacturer', self::COLUMNS['manufacturer'], 120),
                $row->text('model', self::COLUMNS['model'], 160, needed: true) ?? '',
                $row->whole('quantity', self::COLUMNS['quantity'], 100000),
                $row->text('location', self::COLUMNS['location'], 160),
                self::oneOf($row, 'condition', $values, $conditions) ?? EquipmentCondition::Unknown,
                $row->text('remarks', self::COLUMNS['remarks']),
            );
            if ([] === $row->problems()) {
                $records[] = $record;
            }
            $problems = [...$problems, ...$row->problems()];
        }

        return new EquipmentRows($records, $problems, $ignored);
    }

    /**
     * @return array{array<int, string>, list<string>, array<int, list<?string>>} the columns by position, the headings it
     *                                                                            doesn't know, and the rows by their number
     */
    private function rows(string $text): array
    {
        $best = [[], []];
        $rows = [];
        // The separator is the one with which the headings make sense.
        foreach ([';', ',', "\t"] as $separator) {
            $tried = self::parse($text, $separator);
            $columns = $this->columns($tried[array_key_first($tried) ?? 0] ?? []);
            if (\count($columns[0]) > \count($best[0])) {
                [$best, $rows] = [$columns, $tried];
            }
        }
        if (!\in_array('model', $best[0], true)) {
            throw new InvalidExchangeFile('equipment.table_refused.no_headings', ['model' => $this->translator->trans(self::COLUMNS['model'])]);
        }
        $rows = \array_slice($rows, 1, preserve_keys: true);
        if ([] === $rows) {
            throw new InvalidExchangeFile('equipment.table_refused.empty');
        }
        if (\count($rows) > self::MAX_ROWS) {
            throw new InvalidExchangeFile('equipment.table_refused.too_many', ['limit' => self::MAX_ROWS]);
        }

        return [...$best, $rows];
    }

    /** @return array<int, list<?string>> only rows with something in them */
    private static function parse(string $text, string $separator): array
    {
        $file = self::file();
        fwrite($file, $text);
        rewind($file);
        $rows = [];
        for ($number = 1; false !== $cells = fgetcsv($file, null, $separator, '"', ''); ++$number) {
            if (array_any($cells, static fn (?string $cell): bool => '' !== trim($cell ?? ''))) {
                $rows[$number] = $cells;
            }
        }

        return $rows;
    }

    /**
     * @param list<?string> $headings
     *
     * @return array{array<int, string>, list<string>}
     */
    private function columns(array $headings): array
    {
        $names = [];
        foreach (self::COLUMNS as $column => $label) {
            foreach ($this->locales as $locale) {
                $names[SimilarVenues::plain($this->translator->trans($label, locale: $locale))] = $column;
            }
        }
        $columns = [];
        $ignored = [];
        foreach ($headings as $index => $heading) {
            $column = $names[SimilarVenues::plain($heading ?? '')] ?? null;
            if (null !== $column && !\in_array($column, $columns, true)) {
                $columns[$index] = $column;
            } elseif ('' !== $heading = trim($heading ?? '')) {
                $ignored[] = mb_substr($heading, 0, 80);
            }
        }

        return [$columns, $ignored];
    }

    /**
     * @template T of \BackedEnum
     *
     * @param list<T>             $cases
     * @param \Closure(T): string $label
     *
     * @return array<string, T> by every name it goes by
     */
    private function names(array $cases, \Closure $label): array
    {
        $names = [];
        foreach ($cases as $case) {
            $names[SimilarVenues::plain((string) $case->value)] = $case;
            foreach ($this->locales as $locale) {
                $names[SimilarVenues::plain($this->translator->trans($label($case), locale: $locale))] = $case;
            }
        }

        return $names;
    }

    /**
     * @template T of object
     *
     * @param array<string, mixed> $values
     * @param array<string, T>     $names
     *
     * @return ?T
     */
    private static function oneOf(Fields $row, string $column, array $values, array $names): ?object
    {
        $value = $values[$column] ?? '';
        if (!\is_string($value) || '' === $value) {
            return null;
        }
        $found = $names[SimilarVenues::plain($value)] ?? null;
        if (null === $found) {
            $row->complain(self::COLUMNS[$column], 'unknown_value', ['value' => mb_substr($value, 0, 80)]);
        }

        return $found;
    }

    private static function conditionLabel(EquipmentCondition $condition): string
    {
        return 'equipment.condition_'.$condition->value;
    }

    private static function toUtf8(string $content): string
    {
        if (\strlen($content) > self::MAX_BYTES) {
            throw new InvalidExchangeFile('import.refused.too_large', ['size' => intdiv(self::MAX_BYTES, 1_000_000)]);
        }
        // A workbook is a ZIP archive or, before 2007, an OLE file. It is never opened.
        if (str_starts_with($content, "PK\x03\x04") || str_starts_with($content, "\xD0\xCF\x11\xE0")) {
            throw new InvalidExchangeFile('equipment.table_refused.workbook');
        }
        $text = match (true) {
            str_starts_with($content, "\xEF\xBB\xBF") => substr($content, 3),
            str_starts_with($content, "\xFF\xFE") => \UConverter::transcode(substr($content, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($content, "\xFE\xFF") => \UConverter::transcode(substr($content, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($content, 'UTF-8') => $content,
            // What Excel writes on a Slovenian Windows when it isn't asked for UTF-8.
            default => \UConverter::transcode($content, 'UTF-8', 'windows-1250'),
        };
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidExchangeFile('import.refused.damaged');
        }

        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /** @return resource */
    private static function file()
    {
        return fopen('php://temp', 'r+') ?: throw new \RuntimeException('No temporary file.');
    }
}
