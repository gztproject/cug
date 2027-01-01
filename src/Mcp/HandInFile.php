<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\Venue;
use App\Entity\VenueOrigin;
use App\Exchange\ExchangeFormat;
use App\Exchange\InstallationId;
use App\Exchange\SimilarVenues;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Makes an ordinary exchange file of what Claude handed in, so that everything after this is the same as for a file
 * that somebody uploads. It adds what only a machine needs: who the source is, and the ids.
 */
final readonly class HandInFile
{
    public const string SOURCE_NAME = 'Claude';

    public function __construct(
        private InstallationId $installation,
        #[Autowire('%env(SITE_NAME)%')]
        private string $siteName,
    ) {
    }

    /**
     * @param array<mixed> $values the venue, in the form of App\Mcp\VenueSchema
     * @param ?Venue       $venue  the one here that it improves
     */
    public function make(array $values, ?Venue $venue): string
    {
        $here = $this->installation->get();
        // Not this installation itself: what Claude read somewhere has to be told from what people here know.
        $source = Uuid::v5(Uuid::fromString($here), 'claude')->toRfc4122();
        $earlier = null === $venue ? null : array_find($venue->getOrigins()->toArray(), static fn (VenueOrigin $origin): bool => $origin->getSourceId()->toRfc4122() === $source);

        $equipment = self::objects($values['equipment'] ?? null);
        $one = [
            ...$values,
            'id' => ($earlier?->getRecordId() ?? $venue?->getId() ?? Uuid::v4())->toRfc4122(),
            'spaces' => $this->spaces(self::objects($values['spaces'] ?? null), array_column($equipment, 'space_id'), $venue),
            'equipment' => array_map(self::withId(...), $equipment),
            // By this the preview knows for sure which venue it is, whatever it is called.
            'origins' => null === $venue ? [] : [['source_id' => $here, 'source_name' => '' === trim($this->siteName) ? 'CUG' : $this->siteName, 'id' => $venue->getId()->toRfc4122()]],
        ];
        if (null !== $earlier && \is_array($one['provenance'] ?? null)) {
            // What it read the last time is still where the other facts come from.
            $sources = \is_array($one['provenance']['sources'] ?? null) ? $one['provenance']['sources'] : [];
            $one['provenance']['sources'] = \array_slice(array_values(array_unique([...$sources, ...$earlier->getSources()], \SORT_REGULAR)), 0, ExchangeFormat::MAX_SOURCES);
        }

        return json_encode([
            'format' => ExchangeFormat::NAME,
            'version' => ExchangeFormat::VERSION,
            'source' => ['id' => $source, 'name' => self::SOURCE_NAME],
            'venues' => [$one],
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The format wants every space that equipment names, and at least one. Claude only says what is new.
     *
     * @param list<array<mixed>> $spaces
     * @param list<mixed>        $named  by the equipment
     *
     * @return list<array<mixed>>
     */
    private function spaces(array $spaces, array $named, ?Venue $venue): array
    {
        $used = array_map(self::lower(...), array_column($spaces, 'id'));
        $ours = [];
        foreach ($venue?->getActiveSpaces() ?? [] as $space) {
            $id = $space->getId()->toRfc4122();
            if (!\in_array($id, $used, true)) {
                $ours[$id] = $space->getName();
            }
        }
        foreach ($spaces as $index => $space) {
            $name = \is_string($space['name'] ?? null) ? SimilarVenues::plain($space['name']) : '';
            if (!isset($space['id']) && '' !== $name && null !== $id = array_find_key($ours, static fn (string $our): bool => SimilarVenues::plain($our) === $name)) {
                // Under the name it has here, or a capital letter would look like a suggestion to rename it.
                $spaces[$index] = [...$space, 'id' => $id, 'name' => $ours[$id]];
                unset($ours[$id]);
            }
        }
        foreach (array_keys($ours) as $id) {
            if (\in_array($id, array_map(self::lower(...), $named), true)) {
                $spaces[] = ['id' => $id];
            }
        }
        if ([] === $spaces) {
            $spaces[] = [] === $ours ? [] : ['id' => array_key_first($ours)];
        }

        return array_map(self::withSeatingIds(...), array_map(self::withId(...), $spaces));
    }

    /**
     * @param array<mixed> $space
     *
     * @return array<mixed>
     */
    private static function withSeatingIds(array $space): array
    {
        return isset($space['seating']) ? [...$space, 'seating' => array_map(self::withId(...), self::objects($space['seating']))] : $space;
    }

    /**
     * @param array<mixed> $part
     *
     * @return array<mixed>
     */
    private static function withId(array $part): array
    {
        return [...$part, 'id' => $part['id'] ?? Uuid::v4()->toRfc4122()];
    }

    /** @return list<array<mixed>> */
    private static function objects(mixed $list): array
    {
        return array_values(array_filter(\is_array($list) ? $list : [], is_array(...)));
    }

    private static function lower(mixed $id): string
    {
        return \is_string($id) ? strtolower($id) : '';
    }
}
