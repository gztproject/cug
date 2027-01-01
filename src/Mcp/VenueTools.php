<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use App\Api\Presenter;
use App\Entity\Patch;
use App\Entity\Venue;
use App\Exchange\VenueExporter;
use App\Repository\PatchRepository;
use App\Search\Search;
use App\Security\Permission;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class VenueTools
{
    public function __construct(
        private Records $records,
        private VenueExporter $exporter,
        private PatchRepository $patches,
        private Security $security,
    ) {
    }

    #[McpTool(
        name: 'search_venues',
        title: 'Search venues',
        description: 'Finds venues that the person can see, by words of the name, the town, the address or the description. Case and accents don\'t matter, and every word has to be there, so try fewer words before you decide that a venue is missing. Without a query it lists all of them, 50 at a time.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
    )]
    public function search(
        #[Schema(description: 'Words to look for, such as part of the name and the town')]
        string $query = '',
        #[Schema(description: 'next_cursor of the answer before, for the next 50')]
        string $cursor = '',
    ): CallToolResult {
        return Records::answer($this->records->page(Search::VENUES, Venue::class, fn (Venue $venue): array => Records::known([
            'id' => $venue->getId()->toRfc4122(),
            'name' => $venue->getName(),
            'city' => $venue->getCity(),
            'country' => $venue->getCountry(),
            'page' => $this->records->address('app_venue_show', $venue->getId()),
        ]), $query, $cursor));
    }

    #[McpTool(
        name: 'get_venue',
        title: 'Read a venue',
        description: 'Everything that CUG knows about a venue itself: address, access, spaces with their stages, power and bars, all of its equipment, links, and where the facts come from. "venue" has the same form that hand_in_venue takes. What is null or missing isn\'t known. Lengths are in metres. Contact persons are left out.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
        // Claude Code cuts long answers off. A big house has hundreds of pieces of equipment.
        meta: ['anthropic/maxResultSizeChars' => 300_000],
    )]
    public function get(
        #[Schema(description: 'The id from search_venues')]
        string $id,
    ): CallToolResult {
        $venue = $this->records->get(Venue::class, $id);
        $facts = $this->exporter->describe($venue);
        $origins = $facts['origins'] ?? [];
        // Said beside it, or not what somebody hands in.
        unset($facts['id'], $facts['updated_at'], $facts['origins']);
        $facts['equipment'] = array_map(static fn (mixed $item): array => Records::known(\is_array($item) ? $item : []), \is_array($facts['equipment'] ?? null) ? $facts['equipment'] : []);

        return Records::answer([
            'id' => $venue->getId()->toRfc4122(),
            'page' => $this->records->address('app_venue_show', $venue->getId()),
            'can_be_improved' => !$venue->isArchived() && $this->security->isGranted(Permission::EDIT, $venue),
            'archived' => $venue->isArchived(),
            'last_checked_at' => Presenter::time($venue->getLastCheckedAt()),
            'venue' => $facts,
            'sources' => $origins,
            'patches' => array_map(static fn (Patch $patch): array => [
                'id' => $patch->getId()->toRfc4122(),
                'name' => $patch->getName(),
                'space_id' => $patch->getSpace()->getId()->toRfc4122(),
            ], $this->patches->findAtVenue($venue, $this->records->user())),
        ]);
    }
}
