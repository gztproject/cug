<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\User;
use App\Enum\CrewRole;
use PHPUnit\Framework\Attributes\TestWith;

/** What Claude can read: what the person sees on the site, and nothing of it but persons. */
final class McpToolsTest extends AppTestCase
{
    use ClaudeTrait;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->restartWith(['MCP_ENABLED' => 'true']);
        $this->editor = $this->user('nina', ['sever' => CrewRole::Editor]);
    }

    /** A new tool has to be added here on purpose, and only one may leave anything behind. */
    public function testTheToolsReadAndOnlyOneHandsIn(): void
    {
        $tokens = $this->connectClaude($this->editor);
        $this->initialize($tokens);
        $answer = $this->rpc($tokens, 'tools/list');
        $tools = self::in($answer, 'result.tools');
        self::assertIsArray($tools);

        $readOnly = [];
        foreach ($tools as $tool) {
            self::assertIsArray($tool);
            $readOnly[self::textIn($tool, 'name')] = self::in($tool, 'annotations.readOnlyHint');
            self::assertNotEmpty(self::textIn($tool, 'description'));
        }
        ksort($readOnly);
        self::assertSame(['get_patch' => true, 'get_show' => true, 'get_venue' => true, 'hand_in_venue' => false, 'list_performances' => true, 'search_shows' => true, 'search_venues' => true], $readOnly);
    }

    /** Since 2026-07-28 there is no session, and every message says for itself what it speaks. */
    public function testTheNewerProtocolWorksToo(): void
    {
        $this->venue($this->editor, 'sever', false, 'Dvorana Primer');
        $tokens = $this->connectClaude($this->editor);

        $answer = $this->rpc($tokens, 'tools/call', [
            'name' => 'search_venues',
            'arguments' => ['query' => 'primer'],
            '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new \stdClass(), 'io.modelcontextprotocol/clientInfo' => ['name' => 'preizkus', 'version' => '1']],
        ], ['HTTP_MCP_PROTOCOL_VERSION' => '2026-07-28', 'HTTP_MCP_METHOD' => 'tools/call', 'HTTP_MCP_NAME' => 'search_venues']);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Dvorana Primer', self::textIn($answer, 'result.content.0.text'));
        self::assertNull($this->session);
    }

    public function testNobodyReadsThroughClaudeWhatTheyCannotSee(): void
    {
        $other = $this->user('tine', ['jug' => CrewRole::Editor]);
        $shared = $this->venue($other, 'jug', true, 'Odprta dvorana');
        $closed = $this->venue($other, 'jug', false, 'Zaprta dvorana');
        $open = $this->show($other, 'jug', true, 'Odprta predstava');
        $secret = $this->show($other, 'jug', false, 'Zaprta predstava');
        $seen = $this->performance($open, $shared, '2027-03-12');
        $this->performance($open, $closed, '2027-03-13');
        $this->performance($secret, $shared, '2027-03-14');
        $patch = $this->patch($shared, $other, 'jug', false, 'Zaprt patch');
        $tokens = $this->connectClaude($this->editor);

        self::assertSame(['Odprta dvorana'], self::in($this->tool($tokens, 'search_venues'), 'items.*.name'));
        self::assertSame(['Odprta predstava'], self::in($this->tool($tokens, 'search_shows', ['query' => 'predstava']), 'items.*.title'));
        self::assertSame([], self::in($this->tool($tokens, 'search_venues', ['query' => 'zaprta']), 'items'));

        $venue = $this->tool($tokens, 'get_venue', ['id' => $shared->getId()->toRfc4122()]);
        self::assertSame([], self::in($venue, 'patches'));
        self::assertFalse(self::in($venue, 'can_be_improved'));
        foreach (['get_venue' => $closed->getId(), 'get_show' => $secret->getId(), 'get_patch' => $patch->getId()] as $tool => $id) {
            $refused = $this->tool($tokens, $tool, ['id' => $id->toRfc4122()]);
            $missing = $this->tool($tokens, $tool, ['id' => '0190163d-8694-739b-aea5-966c26f8ad90']);
            // Nobody learns from the answer that it exists.
            self::assertSame(str_replace($id->toRfc4122(), '', self::textIn($refused, 'refused')), str_replace('0190163d-8694-739b-aea5-966c26f8ad90', '', self::textIn($missing, 'refused')));
        }

        $year = ['from' => '2027-01-01', 'to' => '2027-12-31'];
        self::assertSame([$seen->getId()->toRfc4122()], self::in($this->tool($tokens, 'list_performances', $year), 'performances.*.id'));
        self::assertSame([$seen->getId()->toRfc4122()], self::in($this->tool($tokens, 'get_show', ['id' => $open->getId()->toRfc4122()]), 'performances.*.id'));
        self::assertArrayHasKey('refused', $this->tool($tokens, 'list_performances', [...$year, 'venue_id' => $closed->getId()->toRfc4122()]));
    }

    public function testAVenueComesWithItsSpacesBarsEquipmentAndPatches(): void
    {
        $venue = $this->venue($this->editor, 'sever', false)->setAccess('Skozi dvorišče.');
        $space = $venue->getActiveSpaces()[0]->setStageWidth('12.50')->setPower('3 × 63 A');
        $item = $this->equipment($venue)->setSpace($space);
        $this->equipment($venue, 'Odpisan reflektor')->archive(new \DateTimeImmutable());
        $patch = $this->patch($venue, $this->editor, 'sever', false);
        $this->em()->flush();
        $tokens = $this->connectClaude($this->editor);

        $answer = $this->tool($tokens, 'get_venue', ['id' => $venue->getId()->toRfc4122()]);

        self::assertSame('http://localhost/venues/'.$venue->getId(), self::in($answer, 'page'));
        self::assertTrue(self::in($answer, 'can_be_improved'));
        self::assertSame('Skozi dvorišče.', self::in($answer, 'venue.access'));
        self::assertSame(12.5, self::in($answer, 'venue.spaces.0.stage_width'));
        self::assertSame('3 × 63 A', self::in($answer, 'venue.spaces.0.power'));
        self::assertSame([['id' => $item->getId()->toRfc4122(), 'space_id' => $space->getId()->toRfc4122(), 'kind' => 'light_fixture', 'category' => 'Profilni reflektorji', 'manufacturer' => 'ETC', 'model' => 'Source Four 26°', 'quantity' => 12, 'condition' => 'unknown']], self::in($answer, 'venue.equipment'));
        self::assertSame([$patch->getId()->toRfc4122()], self::in($answer, 'patches.*.id'));
    }

    public function testAPerformanceWithoutAVenueHasAPlace(): void
    {
        $show = $this->show($this->editor, 'sever', false, 'Nevihta');
        $venue = $this->venue($this->editor, 'sever', false);
        $there = $this->performance($show, $venue, '2027-03-12');
        $elsewhere = new Performance($show)->setPlaceName('Grajski trg')->setStartsOn(new \DateTimeImmutable('2027-03-13'));
        $closed = new Performance($this->show($this->user('tine', ['jug' => CrewRole::Editor]), 'jug', false, 'Zaprta predstava'))->setPlaceName('Skrit vrt')->setStartsOn(new \DateTimeImmutable('2027-03-14'));
        $this->em()->persist($elsewhere);
        $this->em()->persist($closed);
        $this->em()->flush();
        $tokens = $this->connectClaude($this->editor);
        $year = ['from' => '2027-01-01', 'to' => '2027-12-31'];

        $answer = $this->tool($tokens, 'list_performances', $year);
        self::assertSame([$there->getId()->toRfc4122(), $elsewhere->getId()->toRfc4122()], self::in($answer, 'performances.*.id'));
        self::assertNull(self::in($answer, 'performances.1.venue'));
        self::assertSame('Grajski trg', self::in($answer, 'performances.1.place.name'));
        self::assertSame([$there->getId()->toRfc4122()], self::in($this->tool($tokens, 'list_performances', [...$year, 'venue_id' => $venue->getId()->toRfc4122()]), 'performances.*.id'));
        self::assertEqualsCanonicalizing([$there->getId()->toRfc4122(), $elsewhere->getId()->toRfc4122()], self::in($this->tool($tokens, 'get_show', ['id' => $show->getId()->toRfc4122()]), 'performances.*.id'));
    }

    public function testAnEventIsOnlyAmongThePerformances(): void
    {
        $venue = $this->venue($this->editor, 'sever', false);
        $event = new Show($this->editor, $venue->getScope(), oneOff: true)->setTitle('Koncert godbe');
        $this->em()->persist($event);
        $this->performance($event, $venue, '2027-03-12');
        $tokens = $this->connectClaude($this->editor);

        self::assertSame([], self::in($this->tool($tokens, 'search_shows'), 'items'));
        $answer = $this->tool($tokens, 'list_performances', ['from' => '2027-01-01', 'to' => '2027-12-31']);
        self::assertSame(['Koncert godbe', true], [self::in($answer, 'performances.0.show.title'), self::in($answer, 'performances.0.show.one_off')]);
    }

    /** They never agreed to that, and no tool needs them. */
    public function testNoAnswerHasAContactPerson(): void
    {
        $venue = $this->venue($this->editor, 'sever', false);
        $show = $this->show($this->editor, 'sever', false);
        $this->contact($this->editor, 'sever', false, $venue, 'Izmišljena Tehnica');
        $this->contact($this->editor, 'sever', false, $show, 'Izmišljen Vodja');
        $this->performance($show, $venue, '2027-03-12');
        $patch = $this->patch($venue, $this->editor, 'sever', false);
        $tokens = $this->connectClaude($this->editor);

        foreach ([
            ['search_venues', []], ['search_shows', []], ['list_performances', ['from' => '2027-01-01']],
            ['get_venue', ['id' => $venue->getId()->toRfc4122()]], ['get_show', ['id' => $show->getId()->toRfc4122()]], ['get_patch', ['id' => $patch->getId()->toRfc4122()]],
        ] as [$tool, $arguments]) {
            $answer = $this->tool($tokens, $tool, $arguments);
            self::assertArrayNotHasKey('refused', $answer, $tool);
            self::assertDoesNotMatchRegularExpression('/Izmišljena Tehnica|Izmišljen Vodja|Hišni tehnik|40 000|@example|contacts/u', json_encode($answer, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), $tool);
        }
    }

    public function testAPatchComesWithItsHeads(): void
    {
        $patch = $this->patch($this->venue($this->editor, 'sever', false), $this->editor, 'sever', false);
        $tokens = $this->connectClaude($this->editor);

        $answer = $this->tool($tokens, 'get_patch', ['id' => $patch->getId()->toRfc4122()]);

        self::assertSame(1, self::in($answer, 'revision'));
        $heads = self::in($answer, 'heads');
        self::assertIsArray($heads);
        self::assertCount($patch->getLatestRevision()->getHeadCount() ?? -1, $heads);
        self::assertSame($patch->getLatestRevision()->getUniverses(), array_keys(array_count_values(array_filter(array_column($heads, 'universe'), is_int(...)))));
        self::assertArrayHasKey('refused', $this->tool($tokens, 'get_patch', ['id' => $patch->getId()->toRfc4122(), 'revision' => 7]));
    }

    public function testALongListComesInPages(): void
    {
        for ($number = 10; $number < 62; ++$number) {
            $this->venue($this->editor, 'sever', false, 'Dvorana '.$number);
        }
        $tokens = $this->connectClaude($this->editor);

        $first = $this->tool($tokens, 'search_venues', ['query' => 'dvorana']);
        $second = $this->tool($tokens, 'search_venues', ['query' => 'dvorana', 'cursor' => self::textIn($first, 'next_cursor')]);

        self::assertSame(array_map(static fn (int $number): string => 'Dvorana '.$number, range(10, 61)), array_merge((array) self::in($first, 'items.*.name'), (array) self::in($second, 'items.*.name')));
        self::assertArrayNotHasKey('next_cursor', $second);
    }

    /** @param array<string, mixed> $arguments */
    #[TestWith(['search_venues', ['cursor' => 'izmišljen']])]
    #[TestWith(['search_venues', ['query' => ['x']]])]
    #[TestWith(['get_venue', ['id' => "' OR 1=1"]])]
    #[TestWith(['get_venue', []])]
    #[TestWith(['list_performances', ['from' => '2027-02-31']])]
    #[TestWith(['list_performances', ['from' => 'jutri']])]
    #[TestWith(['get_patch', ['id' => 'x', 'revision' => 0]])]
    #[TestWith(['delete_venue', ['id' => 'x']])]
    public function testNonsenseIsRefusedInWords(string $tool, array $arguments): void
    {
        self::assertNotEmpty(self::textIn($this->tool($this->connectClaude($this->editor), $tool, $arguments), 'refused'));
    }
}
