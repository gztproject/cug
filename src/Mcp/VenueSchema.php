<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The form in which Claude hands in a venue: that of an exchange file, read from the same schema, so that the two can't
 * drift apart. It differs where a file and a conversation do: ids may be missing, because only a machine needs them,
 * where the facts come from may not, and a field that doesn't exist is a mistake and not something from a newer CUG.
 *
 * @phpstan-type Schema array<string, mixed>
 */
final readonly class VenueSchema
{
    /** What App\Mcp\HandInFile fills in. */
    private const array NOT_OFFERED = ['id', 'updated_at', 'origins'];
    private const string NEW_ID = 'Only for one that is already in CUG: its id from get_venue. Leave it out for a new one';
    private const array IDS = [
        'space' => self::NEW_ID.', unless equipment names it in space_id. Then make up a UUID.',
        'equipment' => self::NEW_ID.'.',
        'seating' => self::NEW_ID.'.',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%/docs/cug-exchange-1.schema.json')]
        private string $file,
    ) {
    }

    /** @return array{type: 'object', properties: Schema, required: list<string>, additionalProperties: false, '$defs': array<string, Schema>} */
    public function build(): array
    {
        /** @var array{'$defs': array<string, Schema>} $format */
        $format = json_decode((string) file_get_contents($this->file), true, flags: \JSON_THROW_ON_ERROR);
        $parts = array_map(self::strict(...), $format['$defs']);

        foreach (self::IDS as $name => $description) {
            $parts[$name] = self::with($parts[$name], ['id' => ['$ref' => '#/$defs/id', 'description' => $description]]);
            $parts[$name]['required'] = self::without($parts[$name]['required'] ?? [], ['id']);
        }
        $parts['provenance']['type'] = 'object';
        $parts['provenance']['required'] = ['confidence', 'checked_on', 'sources'];
        $parts['provenance'] = self::with($parts['provenance'], [
            'sources' => ['description' => 'The address of every page and document that you read this from. Empty only when the person gave it to you themselves; then say so in notes.', 'type' => 'array', 'maxItems' => 50, 'items' => ['$ref' => '#/$defs/url']],
        ]);
        $venue = $parts['venue'];
        $venue['properties'] = array_diff_key(self::properties($venue), array_flip(self::NOT_OFFERED));
        $venue['required'] = ['name', 'provenance'];
        $parts = array_diff_key($parts, ['venue' => 1, 'origin' => 1]);

        return [
            'type' => 'object',
            'properties' => [
                'venue' => ['description' => 'The venue. Leave out every field that you know nothing new about; what is missing never erases anything.', ...$venue],
                'venue_id' => ['description' => 'The id of the venue in CUG that this improves, from search_venues. Without it, the venue is a new one.', 'type' => ['string', 'null']],
            ],
            'required' => ['venue'],
            'additionalProperties' => false,
            '$defs' => $parts,
        ];
    }

    /**
     * A reader of files takes a kind that it doesn't know as missing. Here it is better to hear about it.
     *
     * @param Schema $part
     *
     * @return Schema
     */
    private static function strict(array $part): array
    {
        $properties = self::properties($part);
        if ([] === $properties) {
            return $part;
        }
        foreach ($properties as $name => $property) {
            if (\is_array($property) && \is_array($property['examples'] ?? null)) {
                $properties[$name] = ['enum' => [...$property['examples'], null], ...array_intersect_key($property, ['description' => 1])];
            }
        }
        unset($part['$comment']);

        return [...$part, 'properties' => $properties, 'additionalProperties' => false];
    }

    /**
     * @param Schema                $part
     * @param array<string, Schema> $properties
     *
     * @return Schema
     */
    private static function with(array $part, array $properties): array
    {
        return [...$part, 'properties' => [...self::properties($part), ...$properties]];
    }

    /**
     * @param Schema $part
     *
     * @return array<mixed>
     */
    private static function properties(array $part): array
    {
        return \is_array($part['properties'] ?? null) ? $part['properties'] : [];
    }

    /**
     * @param list<string> $names
     *
     * @return list<mixed>
     */
    private static function without(mixed $list, array $names): array
    {
        return array_values(array_diff(\is_array($list) ? array_filter($list, is_string(...)) : [], $names));
    }
}
