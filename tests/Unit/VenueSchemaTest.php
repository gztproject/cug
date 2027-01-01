<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\EquipmentKind;
use App\Mcp\VenueSchema;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** The form that Claude fills in follows the format of the files, and is stricter about what it doesn't know. */
final class VenueSchemaTest extends TestCase
{
    private const array FROM = ['confidence' => 'high', 'checked_on' => '2026-12-30', 'sources' => []];

    public function testItHasEveryFieldOfTheFormatButTheOnesOfAMachine(): void
    {
        $format = self::decode((string) file_get_contents(__DIR__.'/../../docs/cug-exchange-1.schema.json'));
        $form = self::decode(json_encode(self::schema()->build(), \JSON_THROW_ON_ERROR));

        self::assertSame(['id', 'updated_at', 'origins'], array_values(array_diff(self::fields($format['$defs']['venue'] ?? null), self::fields($form['properties']['venue'] ?? null))));
        foreach (['space', 'bar', 'equipment', 'seating', 'section', 'link', 'provenance'] as $part) {
            if (isset($format['$defs'][$part])) {
                self::assertSame(self::fields($format['$defs'][$part]), self::fields($form['$defs'][$part] ?? null), $part);
            }
        }
        $equipment = $form['$defs']['equipment']['properties'] ?? null;
        self::assertIsArray($equipment);
        self::assertIsArray($equipment['kind']);
        self::assertSame([...array_column(EquipmentKind::cases(), 'value'), null], $equipment['kind']['enum']);
    }

    /** Whatever is referred to has to be there, or a client may refuse all the tools because of it. */
    public function testEveryReferenceLeadsSomewhere(): void
    {
        $form = self::schema()->build();
        preg_match_all('~"#/\$defs/(\w+)"~', json_encode($form, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES), $found);

        self::assertNotEmpty($found[1]);
        self::assertSame([], array_diff($found[1], array_keys($form['$defs'])));
    }

    /** @param array<string, mixed> $venue */
    #[TestWith([['name' => 'Dvorana', 'provenance' => self::FROM], true])]
    #[TestWith([['name' => 'Dvorana', 'spaces' => [['name' => 'Oder']], 'equipment' => [['category' => 'x', 'model' => 'x', 'quantity' => 1]], 'provenance' => self::FROM], true])]
    #[TestWith([['name' => 'Dvorana'], false])]
    #[TestWith([['name' => 'Dvorana', 'provenance' => null], false])]
    #[TestWith([['name' => 'Dvorana', 'provenance' => ['confidence' => 'high']], false])]
    #[TestWith([['name' => 'Dvorana', 'telefon' => '1', 'provenance' => self::FROM], false])]
    #[TestWith([['name' => 'Dvorana', 'spaces' => [['width' => 12]], 'provenance' => self::FROM], false])]
    public function testWhatFits(array $venue, bool $fits): void
    {
        $form = json_decode(json_encode(self::schema()->build(), \JSON_THROW_ON_ERROR), flags: \JSON_THROW_ON_ERROR);
        self::assertIsObject($form);

        self::assertSame($fits, new Validator()->validate(json_decode(json_encode(['venue' => $venue], \JSON_THROW_ON_ERROR)), $form)->isValid());
    }

    private static function schema(): VenueSchema
    {
        return new VenueSchema(__DIR__.'/../../docs/cug-exchange-1.schema.json');
    }

    /** @return array<string, array<string, array<string, mixed>>> */
    private static function decode(string $json): array
    {
        /** @var array<string, array<string, array<string, mixed>>> $data */
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return $data;
    }

    /** @return list<int|string> */
    private static function fields(mixed $part): array
    {
        self::assertIsArray($part);
        self::assertIsArray($part['properties'] ?? null);

        return array_keys($part['properties']);
    }
}
