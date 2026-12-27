<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\Confidence;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Enum\LinkKind;
use App\Exchange\ExchangeFormat;
use App\Exchange\ExchangeReader;
use App\Exchange\InvalidExchangeFile;
use App\Tests\Support\SampleExchange;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ExchangeReaderTest extends TestCase
{
    private const string DOCS = __DIR__.'/../../docs/';

    public function testReadsTheExampleInTheDocumentation(): void
    {
        $json = (string) file_get_contents(self::DOCS.'example.cug.json');
        self::assertTrue(self::fitsTheSchema($json));

        $file = new ExchangeReader()->read("\xEF\xBB\xBF".$json);

        self::assertSame('Invented collection', $file->sourceName);
        self::assertCount(1, $file->venues);
        $venue = $file->venues[0];
        self::assertSame([], $venue->problems);
        self::assertSame(['Example House of Culture', 46.123456, '+386 1 000 00 00'], [$venue->name, $venue->latitude, $venue->phone]);
        self::assertSame(['10.50', '8.00', 320], [$venue->spaces[0]->stageWidth, $venue->spaces[0]->stageDepth, $venue->spaces[0]->capacity]);
        self::assertSame([12, EquipmentCondition::Good, $venue->spaces[0]->id], [$venue->equipment[0]->quantity, $venue->equipment[0]->condition, $venue->equipment[0]->spaceId]);
        self::assertSame([EquipmentKind::LightFixture, 'Profile spots'], [$venue->equipment[0]->kind, $venue->equipment[0]->category]);
        self::assertSame(LinkKind::Plan, $venue->links[0]->kind);
        // The first origin comes first, the file that it came in last.
        self::assertSame(['The crew that wrote it down first', 'Invented collection'], array_column($venue->identities, 'sourceName'));
        self::assertSame([Confidence::High, Confidence::Medium], array_column($venue->identities, 'confidence'));
    }

    public function testFieldsItDoesNotKnowAreIgnored(): void
    {
        $json = SampleExchange::json([SampleExchange::venue(['seating' => ['x'], 'owner' => 'nekdo', 'attribution' => ['© Primer']])], ['shows' => [], 'contacts' => [['name' => 'x']]]);

        self::assertTrue(self::fitsTheSchema($json));
        self::assertSame([], new ExchangeReader()->read($json)->venues[0]->problems);
    }

    public function testAKindOfEquipmentMayBeMissingOrNew(): void
    {
        $json = SampleExchange::json([SampleExchange::venue(['equipment' => [
            SampleExchange::item(),
            SampleExchange::item(['kind' => 'light_laser']),
            SampleExchange::item(['kind' => 'sound_console', 'category' => 'sound_console']),
        ]])]);

        self::assertTrue(self::fitsTheSchema($json));
        $venue = new ExchangeReader()->read($json)->venues[0];
        self::assertSame([], $venue->problems);
        self::assertSame(
            [[null, 'Profilni reflektorji'], [null, 'Profilni reflektorji'], [EquipmentKind::SoundConsole, null]],
            array_map(static fn ($item): array => [$item->kind, $item->category], $venue->equipment),
        );
    }

    public function testTheDocumentationHasEveryKindOfEquipment(): void
    {
        /** @var array{'$defs': array{equipment: array{properties: array{kind: array{examples: list<string>}}}}} $schema */
        $schema = json_decode((string) file_get_contents(self::DOCS.'cug-exchange-1.schema.json'), true, flags: \JSON_THROW_ON_ERROR);
        $kinds = array_column(EquipmentKind::cases(), 'value');

        self::assertSame($kinds, $schema['$defs']['equipment']['properties']['kind']['examples']);
        preg_match_all('/`((?:sound|light|video|other)_[a-z]+)`/', (string) file_get_contents(self::DOCS.'exchange.md'), $found);
        self::assertSame($kinds, $found[1]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function uselessFiles(): iterable
    {
        yield 'nothing' => ['', 'damaged'];
        yield 'no JSON' => ['<html>', 'damaged'];
        yield 'cut off' => [substr(SampleExchange::json(), 0, -5), 'damaged'];
        yield 'not UTF-8' => [str_replace('Izmislek', "\xE8\xFF", SampleExchange::json()), 'damaged'];
        yield 'too deep' => [str_repeat('[', 10000).str_repeat(']', 10000), 'damaged'];
        yield 'a list' => ['[1, 2]', 'another_kind'];
        yield 'a number' => ['5', 'another_kind'];
        yield 'a venue file of Unbound 512' => [SampleExchange::json(null, ['format' => 'unbound512-venue']), 'another_kind'];
        yield 'newer' => [SampleExchange::json(null, ['version' => 2]), 'newer'];
        yield 'version as text' => [SampleExchange::json(null, ['version' => '1']), 'damaged'];
        yield 'version zero' => [SampleExchange::json(null, ['version' => 0]), 'damaged'];
        yield 'no source' => [SampleExchange::json(null, ['source' => null]), 'no_source'];
        yield 'source is a list' => [SampleExchange::json(null, ['source' => ['x']]), 'no_source'];
        yield 'source without a number' => [SampleExchange::json(null, ['source' => ['id' => 'x', 'name' => 'y']]), 'no_source'];
        yield 'no venues' => [SampleExchange::json([]), 'empty'];
        yield 'venues by name' => [SampleExchange::json(null, ['venues' => ['x' => []]]), 'damaged'];
        yield 'too many venues' => [SampleExchange::json(array_fill(0, 501, [])), 'too_many'];
        yield 'too much equipment' => [SampleExchange::json([['equipment' => array_fill(0, 3000, 1)], ['links' => array_fill(0, 2001, 1)]]), 'too_many_parts'];
        yield 'too large' => [str_pad(SampleExchange::json(), ExchangeFormat::MAX_BYTES + 1), 'too_large'];
    }

    #[DataProvider('uselessFiles')]
    public function testRefusesTheWholeFile(string $content, string $reason): void
    {
        try {
            new ExchangeReader()->read($content);
        } catch (InvalidExchangeFile $problem) {
            self::assertSame('import.refused.'.$reason, $problem->reason);

            return;
        }
        self::fail('It was accepted.');
    }

    /** Many small lists take the most memory for their size. */
    #[TestWith(['[0],'])]
    #[TestWith(['{"a":0},'])]
    public function testTheWorstFileOfTheLargestSizeFitsIntoMemory(string $piece): void
    {
        $start = '{"format":"cug-exchange","version":1,"x":[';
        $content = $start.str_repeat($piece, intdiv(ExchangeFormat::MAX_BYTES - 100, \strlen($piece))).'0]}';
        memory_reset_peak_usage();
        $before = memory_get_usage();
        try {
            new ExchangeReader()->read($content);
        } catch (InvalidExchangeFile) {
        }

        self::assertLessThan(350_000_000, memory_get_peak_usage() - $before);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function badVenues(): iterable
    {
        $id = SampleExchange::id();
        yield 'no id' => [['id' => null], 'not_id'];
        yield 'an id of another kind' => [['id' => '17'], 'not_id'];
        yield 'no name' => [['name' => ''], 'missing'];
        yield 'a name that is a number' => [['name' => 5], 'not_text'];
        yield 'a name that is a list' => [['name' => ['x']], 'not_text'];
        yield 'a long name' => [['name' => str_repeat('č', 161)], 'too_long'];
        yield 'long remarks' => [['remarks' => str_repeat('x', 20001)], 'too_long'];
        yield 'latitude as text' => [['latitude' => '46', 'longitude' => 14], 'not_number'];
        yield 'latitude off the map' => [['latitude' => 91, 'longitude' => 14], 'out_of_range'];
        yield 'half a location' => [['latitude' => 46.1], 'half_a_location'];
        yield 'no spaces' => [['spaces' => []], 'missing'];
        yield 'spaces by name' => [['spaces' => ['x' => ['id' => $id]]], 'not_list'];
        yield 'a space that is text' => [['spaces' => ['x']], 'not_object'];
        yield 'a stage of a kilometre' => [['spaces' => [['id' => $id, 'stage_width' => 1000.5]]], 'out_of_range'];
        yield 'a negative stage' => [['spaces' => [['id' => $id, 'stage_width' => -1]]], 'out_of_range'];
        yield 'half a seat' => [['spaces' => [['id' => $id, 'capacity' => 1.5]]], 'not_whole'];
        yield 'equipment without a number' => [['equipment' => [['id' => $id, 'category' => 'x', 'model' => 'y']]], 'missing'];
        yield 'a kind that is a number' => [['equipment' => [SampleExchange::item(['kind' => 3])]], 'not_text'];
        yield 'an unknown condition' => [['equipment' => [SampleExchange::item(['condition' => 'kaput'])]], 'not_a_choice'];
        yield 'javascript as a website' => [['website' => 'javascript:alert(1)'], 'not_web_address'];
        yield 'a hidden address' => [['website' => 'https://example.org@evil.example'], 'not_web_address'];
        yield 'an address on disk' => [['links' => [SampleExchange::link(['url' => 'file:///etc/passwd'])]], 'not_web_address'];
        yield 'an address without a protocol' => [['links' => [SampleExchange::link(['url' => '//example.org/x'])]], 'not_web_address'];
        yield 'an address with a space' => [['links' => [SampleExchange::link(['url' => 'https://example.org/a b'])]], 'not_web_address'];
        yield 'a data address as a source' => [['provenance' => ['sources' => ['data:text/html,x']]], 'not_web_address'];
        yield 'an unknown kind of link' => [['links' => [SampleExchange::link(['kind' => 'video'])]], 'not_a_choice'];
        yield 'an unknown confidence' => [['provenance' => ['confidence' => 'sure']], 'not_a_choice'];
        yield 'a time instead of a day' => [['provenance' => ['checked_on' => '2026-01-01T10:00:00Z']], 'not_day'];
        yield 'too many sources' => [['provenance' => ['sources' => array_fill(0, 51, 'https://example.org/')]], 'too_many'];
        yield 'too many origins' => [['origins' => array_fill(0, 21, ['source_id' => $id, 'source_name' => 'x', 'id' => $id])], 'too_many'];
        yield 'an origin without a name' => [['origins' => [['source_id' => $id, 'id' => $id]]], 'missing'];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('badVenues')]
    public function testSaysWhatIsWrongWithOneVenue(array $changes, string $message): void
    {
        $json = SampleExchange::json([SampleExchange::venue($changes), SampleExchange::venue()]);
        $venues = new ExchangeReader()->read($json)->venues;

        self::assertContains('import.problem.'.$message, array_column($venues[0]->problems, 'message'));
        self::assertSame([], $venues[1]->problems, 'The other one is fine.');
        self::assertFalse(self::fitsTheSchema($json), 'The schema says the same.');
    }

    /** What a schema can't say. */
    public function testSaysWhatOnlyTheReaderNotices(): void
    {
        $id = SampleExchange::id();
        $venues = new ExchangeReader()->read(SampleExchange::json([
            SampleExchange::venue(['id' => $id]),
            SampleExchange::venue(['id' => strtoupper($id)]),
            SampleExchange::venue(['equipment' => [SampleExchange::item(['space_id' => $id])]]),
            SampleExchange::venue(['spaces' => [SampleExchange::space(['id' => $id]), SampleExchange::space(['id' => $id])]]),
            SampleExchange::venue(['name' => "Dvo\0rana"]),
            SampleExchange::venue(['name' => "Dvorana \u{202E}gpj.exe"]),
            SampleExchange::venue(['provenance' => ['checked_on' => '2026-02-31']]),
        ]))->venues;

        self::assertSame(
            [[], ['repeated'], ['unknown_space'], ['repeated'], ['characters'], ['characters'], ['not_day']],
            array_map(static fn ($venue): array => array_map(static fn ($problem): string => substr($problem->message, \strlen('import.problem.')), $venue->problems), $venues),
        );
    }

    private static function fitsTheSchema(string $json): bool
    {
        $schema = json_decode((string) file_get_contents(self::DOCS.'cug-exchange-1.schema.json'), flags: \JSON_THROW_ON_ERROR);
        \assert(\is_object($schema));

        return new Validator()->validate(json_decode($json, flags: \JSON_THROW_ON_ERROR), $schema)->isValid();
    }
}
