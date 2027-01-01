<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use App\Api\Presenter;
use App\Calendar\SiteTime;
use App\Entity\Show;
use App\Entity\Venue;
use App\Repository\PerformanceRepository;
use App\Search\Search;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

final readonly class ShowTools
{
    private const int MOST_PERFORMANCES = 100;
    private const string DAY = '^\d{4}-\d{2}-\d{2}$';

    public function __construct(
        private Records $records,
        private Presenter $presenter,
        private PerformanceRepository $performances,
        private SiteTime $time,
    ) {
    }

    #[McpTool(
        name: 'search_shows',
        title: 'Search shows',
        description: 'Finds shows that the person can see, by words of the title, the company or the description. Without a query it lists all of them, 50 at a time. An archived show is over. Events that happen once and have no show are only in list_performances.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function search(
        #[Schema(description: 'Words to look for')]
        string $query = '',
        #[Schema(description: 'next_cursor of the answer before, for the next 50')]
        string $cursor = '',
    ): CallToolResult {
        return Records::answer($this->records->page(Search::SHOWS, Show::class, fn (Show $show): array => Records::known([
            'id' => $show->getId()->toRfc4122(),
            'title' => $show->getTitle(),
            'company' => $show->getCompany(),
            'status' => $show->getStatus()->value,
            'archived' => $show->isArchived(),
            'page' => $this->records->address('app_show_show', $show->getId()),
        ]), $query, $cursor));
    }

    #[McpTool(
        name: 'get_show',
        title: 'Read a show',
        description: 'A show with its description, remarks and all of its performances that the person can see, newest first, with the patch that was used and what went wrong. A performance that isn\'t at a venue has a "place" instead. Contact persons and files are left out.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function get(
        #[Schema(description: 'The id from search_shows')]
        string $id,
    ): CallToolResult {
        $show = $this->records->get(Show::class, $id);
        $facts = $this->presenter->show($show, [], $this->performances->findOfShow($show, $this->records->user()), []);
        // Empty lists would say that there are none.
        unset($facts['contacts'], $facts['attachments']);

        return Records::answer(['page' => $this->records->address('app_show_show', $show->getId()), ...$facts]);
    }

    #[McpTool(
        name: 'list_performances',
        title: 'List performances',
        description: 'Performances of all shows that the person can see, between two days, soonest first, at most 100. One that isn\'t at a venue, such as in a garden, has a "place" instead. Where "one_off" is true, it is an event that happens once, mostly of others, and not a show. Ask about a venue with an early "from" to read what went wrong there before.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function performances(
        #[Schema(description: 'First day as YYYY-MM-DD. Without it: today', pattern: self::DAY)]
        ?string $from = null,
        #[Schema(description: 'Last day as YYYY-MM-DD. Without it: a year after the first', pattern: self::DAY)]
        ?string $to = null,
        #[Schema(description: 'Only at this venue, by its id from search_venues')]
        ?string $venue_id = null,
    ): CallToolResult {
        $first = null === $from ? $this->time->today() : $this->day($from);
        $last = null === $to ? $first->modify('+1 year') : $this->day($to);
        $venue = null === $venue_id ? null : $this->records->get(Venue::class, $venue_id);
        $found = $this->performances->findBetween($this->records->user(), $first, $last, $venue, self::MOST_PERFORMANCES + 1);

        return Records::answer([
            'from' => $first->format('Y-m-d'),
            'to' => $last->format('Y-m-d'),
            'performances' => array_map($this->presenter->performance(...), \array_slice($found, 0, self::MOST_PERFORMANCES)),
            // The next question can begin where this answer ends.
            'there_are_more' => \count($found) > self::MOST_PERFORMANCES,
        ]);
    }

    private function day(string $text): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $text, new \DateTimeZone('UTC'));

        return false !== $day && $day->format('Y-m-d') === $text ? $day : throw $this->records->refusal('mcp.no_day', ['text' => mb_substr($text, 0, 20)]);
    }
}
