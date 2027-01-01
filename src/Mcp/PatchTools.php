<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use App\Api\Presenter;
use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Patch\InvalidVenueFile;
use App\Patch\PatchHead;
use App\Patch\PatchManager;
use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Schema\ToolAnnotations;

final readonly class PatchTools
{
    /** More than any rig has, and still an answer that somebody can read. */
    private const int MOST_HEADS = 2000;

    public function __construct(
        private Records $records,
        private PatchManager $manager,
    ) {
    }

    #[McpTool(
        name: 'get_patch',
        title: 'Read a lighting patch',
        description: 'A lighting patch of a venue: its revisions and the heads of one of them, each with its number on the console, type, mode, DMX universe and first channel (1 to 512). A head without an address isn\'t patched yet. x is millimetres from the middle of the stage to the audience\'s right, y from its front edge back, z above the floor, bar what it hangs on. The ids of patches come with get_venue.',
        annotations: new ToolAnnotations(readOnlyHint: true, openWorldHint: false),
        meta: ['anthropic/maxResultSizeChars' => 300_000],
    )]
    public function get(
        #[Schema(description: 'The id of the patch')]
        string $id,
        #[Schema(description: 'The number of a revision. Without it: the newest', minimum: 1)]
        ?int $revision = null,
    ): CallToolResult {
        $patch = $this->records->get(Patch::class, $id);
        $shown = null === $revision ? $patch->getLatestRevision() : $patch->getRevisions()->findFirst(static fn (int $index, PatchRevision $one): bool => $one->getNumber() === $revision);
        if (null === $shown) {
            throw $this->records->refusal('mcp.no_revision', ['number' => $revision]);
        }
        try {
            $file = $this->manager->read($shown);
        } catch (InvalidVenueFile) {
            $file = null;
        }
        $venue = $patch->getVenue();
        $heads = $file->heads ?? null;

        return Records::answer([
            'id' => $patch->getId()->toRfc4122(),
            'name' => $patch->getName(),
            'page' => $this->records->address('app_patch_show', $patch->getId()),
            'archived' => $patch->isArchived(),
            'venue' => ['id' => $venue->getId()->toRfc4122(), 'name' => $venue->getName(), 'city' => $venue->getCity()],
            'space' => ['id' => $patch->getSpace()->getId()->toRfc4122(), 'name' => $patch->getSpace()->getName()],
            'revisions' => array_map(self::revision(...), array_values($patch->getRevisions()->toArray())),
            'revision' => $shown->getNumber(),
            'notes' => $file?->notes,
            // Null when a newer app wrote the file in a form that this server doesn't know.
            'heads' => null === $heads ? null : array_map(self::head(...), \array_slice($heads, 0, self::MOST_HEADS)),
            'heads_left_out' => max(0, \count($heads ?? []) - self::MOST_HEADS),
        ]);
    }

    /** @return array<string, mixed> */
    private static function revision(PatchRevision $revision): array
    {
        return [
            'number' => $revision->getNumber(),
            'note' => $revision->getNote(),
            'created_at' => Presenter::time($revision->getCreatedAt()),
            'head_count' => $revision->getHeadCount(),
            'universes' => $revision->getUniverses(),
        ];
    }

    /** @return array<string, mixed> */
    private static function head(PatchHead $head): array
    {
        return Records::known([
            'number' => $head->number,
            'name' => $head->name,
            'type' => $head->type,
            'mode' => $head->mode,
            'universe' => $head->universe,
            'address' => $head->address,
            'channels' => $head->channels,
            'x' => $head->x,
            'y' => $head->y,
            'z' => $head->z,
            'bar' => $head->bar,
        ]);
    }
}
