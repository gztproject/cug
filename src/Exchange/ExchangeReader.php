<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\SeatingPlan;
use App\Entity\Space;
use App\Enum\BarKind;
use App\Enum\Confidence;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Enum\LinkKind;
use App\Enum\SeatingSide;
use App\Patch\VenueFileReader;
use App\Seating\InvalidRows;
use App\Seating\Row;
use App\Seating\RowReader;
use App\Seating\Section;
use App\Stage\Bar;

/**
 * Reads an exchange file. It comes from somebody else, so everything in it is checked, and nothing is opened
 * or fetched. What the entities know themselves, such as which countries exist, ImportPlanner checks after this.
 */
final readonly class ExchangeReader
{
    /** @throws InvalidExchangeFile */
    public function read(string $content): ExchangeFile
    {
        if (\strlen($content) > ExchangeFormat::MAX_BYTES) {
            throw new InvalidExchangeFile('import.refused.too_large', ['size' => intdiv(ExchangeFormat::MAX_BYTES, 1_000_000)]);
        }
        // Editors on Windows like to put this in front.
        $content = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content;
        try {
            $data = json_decode($content, true, ExchangeFormat::MAX_DEPTH, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidExchangeFile('import.refused.damaged');
        }
        if (!\is_array($data) || ExchangeFormat::NAME !== ($data['format'] ?? null)) {
            throw new InvalidExchangeFile('import.refused.another_kind');
        }
        $version = $data['version'] ?? null;
        if (!\is_int($version) || $version < 1) {
            throw new InvalidExchangeFile('import.refused.damaged');
        }
        if ($version > ExchangeFormat::VERSION) {
            throw new InvalidExchangeFile('import.refused.newer', ['version' => $version]);
        }

        $file = new Fields($data);
        $source = $file->object('source', 'import.source');
        $sourceId = $source->id('id');
        $sourceName = $source->text('name', 'import.source', 160, needed: true);
        if (null === $sourceId || null === $sourceName) {
            throw new InvalidExchangeFile('import.refused.no_source');
        }
        if ([] !== $file->problems()) {
            throw new InvalidExchangeFile('import.refused.damaged');
        }

        $venues = $data['venues'] ?? null;
        if (!\is_array($venues) || !array_is_list($venues)) {
            throw new InvalidExchangeFile('import.refused.damaged');
        }
        if ([] === $venues) {
            throw new InvalidExchangeFile('import.refused.empty');
        }
        if (\count($venues) > ExchangeFormat::MAX_VENUES) {
            throw new InvalidExchangeFile('import.refused.too_many', ['limit' => ExchangeFormat::MAX_VENUES]);
        }
        $parts = 0;
        foreach ($venues as $venue) {
            foreach (['spaces', 'equipment', 'links'] as $list) {
                $parts += \is_array($venue) && \is_array($venue[$list] ?? null) ? \count($venue[$list]) : 0;
            }
            foreach (\is_array($venue) && \is_array($venue['spaces'] ?? null) ? $venue['spaces'] : [] as $space) {
                $parts += \is_array($space) && \is_array($space['seating'] ?? null) ? \count($space['seating']) : 0;
            }
        }
        if ($parts > ExchangeFormat::MAX_PARTS) {
            throw new InvalidExchangeFile('import.refused.too_many_parts', ['limit' => ExchangeFormat::MAX_PARTS]);
        }

        $records = [];
        $seen = [];
        $seats = 0;
        foreach ($venues as $index => $venue) {
            $records[] = $this->venue($index + 1, \is_array($venue) ? $venue : [], $sourceId, $sourceName, $seen, $seats);
        }

        return new ExchangeFile($sourceId, $sourceName, $records);
    }

    /**
     * @param array<mixed>        $values
     * @param array<string, true> $seen   the ids so far
     * @param int                 $seats  how many there were so far
     */
    private function venue(int $number, array $values, string $sourceId, string $sourceName, array &$seen, int &$seats): VenueRecord
    {
        $venue = new Fields($values);
        $id = $venue->id('id');
        if (null !== $id && isset($seen[$id])) {
            $venue->complain('import.field.id', 'repeated');
        }
        $seen[$id ?? ''] = true;

        $latitude = $venue->number('latitude', 'venue.latitude', -90, 90);
        $longitude = $venue->number('longitude', 'venue.longitude', -180, 180);
        if ((null === $latitude) !== (null === $longitude)) {
            $venue->complain('map.location', 'half_a_location');
        }

        $spaces = $this->spaces($venue, $seats);
        $equipment = $this->equipment($venue, array_column($spaces, 'id'));
        $links = $this->links($venue);
        $identities = [];
        foreach ($venue->objects('origins', 'origin.title', ExchangeFormat::MAX_ORIGINS) as $origin) {
            $identity = $this->identity(
                $origin,
                $origin->id('source_id') ?? '',
                $origin->text('source_name', 'import.source', 160, needed: true) ?? '',
                $origin->id('id') ?? '',
            );
            $identities[$identity->key()] ??= $identity;
            $venue->adopt($origin);
        }
        // The file is the last one to have passed it on.
        $own = $this->identity($venue, $sourceId, $sourceName, $id ?? '');
        unset($identities[$own->key()]);

        return new VenueRecord(
            $number,
            $venue->text('name', 'venue.name', 160, needed: true) ?? '',
            $venue->text('address', 'venue.address', 255),
            $venue->text('postal_code', 'venue.postal_code', 16),
            $venue->text('city', 'venue.city', 120),
            $venue->text('country', 'venue.country', 2),
            null === $latitude ? null : round($latitude, 6),
            null === $longitude ? null : round($longitude, 6),
            $venue->url('website', 'venue.website', 255),
            $venue->text('phone', 'venue.phone', 120),
            $venue->text('email', 'venue.email', 180),
            $venue->text('access', 'venue.access'),
            $venue->text('remarks', 'venue.remarks'),
            $spaces,
            $equipment,
            $links,
            [...array_values($identities), $own],
            $venue->problems(),
        );
    }

    private function identity(Fields $holder, string $sourceId, string $sourceName, string $recordId): Identity
    {
        $provenance = $holder->object('provenance', 'origin.title');
        $identity = new Identity(
            $sourceId,
            $sourceName,
            $recordId,
            $provenance->choice('confidence', 'origin.confidence', Confidence::class),
            $provenance->day('checked_on', 'origin.checked_on'),
            $provenance->text('notes', 'origin.notes'),
            $provenance->texts('sources', 'origin.sources', ExchangeFormat::MAX_SOURCES, 2000, urls: true),
        );
        $holder->adopt($provenance);

        return $identity;
    }

    /** @return list<SpaceRecord> */
    private function spaces(Fields $venue, int &$seats): array
    {
        $spaces = [];
        $seen = [];
        $seenPlans = [];
        foreach ($venue->objects('spaces', 'space.plural', ExchangeFormat::MAX_PARTS, needed: true) as $space) {
            $id = $this->partId($space, $seen);
            $spaces[] = new SpaceRecord(
                $id,
                $space->text('name', 'space.name', 120),
                $space->metres('stage_width', 'space.stage_width'),
                $space->metres('stage_depth', 'space.stage_depth'),
                $space->metres('stage_height', 'space.stage_height'),
                $space->whole('capacity', 'space.capacity', 1000000),
                $space->text('power', 'space.power'),
                $space->text('dmx_points', 'space.dmx_points'),
                $space->text('rigging', 'space.rigging'),
                $space->text('remarks', 'space.remarks'),
                $this->seating($space, $seenPlans, $seats),
                self::bars($space),
            );
            $venue->adopt($space);
        }

        return $spaces;
    }

    /**
     * Whether the rows can be read, ImportPlanner finds out. Here they are only counted.
     *
     * @param array<string, true> $seen
     *
     * @return list<SeatingRecord>
     */
    private function seating(Fields $space, array &$seen, int &$seats): array
    {
        $plans = [];
        foreach ($space->objects('seating', 'seating.plural', ExchangeFormat::MAX_PARTS) as $plan) {
            $id = $this->partId($plan, $seen);
            $name = $plan->text('name', 'seating.name', 120, needed: true);
            $sections = [];
            foreach ($plan->objects('sections', 'seating.sections', SeatingPlan::MOST_SECTIONS) as $part) {
                $section = new Section();
                $section->name = $part->text('name', 'seating.section_name', 80, needed: true) ?? '';
                // A newer CUG may know more sides. The rows are right all the same.
                $section->side = SeatingSide::tryFrom($part->text('side', 'seating.side', 20) ?? '') ?? SeatingSide::Centre;
                $section->rows = $part->text('rows', 'seating.rows', needed: true) ?? '';
                $section->accessible = $part->text('accessible', 'seating.accessible') ?? '';
                $section->restricted = $part->text('restricted', 'seating.restricted') ?? '';
                if ($seats <= ExchangeFormat::MAX_SEATS) {
                    $seats += self::seatsIn($section);
                }
                $sections[] = $section;
                $plan->adopt($part);
            }
            $plans[] = new SeatingRecord($id, $name, $plan->text('remarks', 'seating.remarks'), $sections);
            $space->adopt($plan);
        }
        if ($seats > ExchangeFormat::MAX_SEATS) {
            $space->complain('seating.plural', 'too_many_seats', ['limit' => ExchangeFormat::MAX_SEATS]);
        }

        return $plans;
    }

    /** @return list<Bar> */
    private static function bars(Fields $space): array
    {
        $bars = [];
        foreach ($space->objects('bars', 'bar.title', Space::MOST_BARS) as $part) {
            $bar = new Bar();
            $bar->name = $part->text('name', 'bar.name', VenueFileReader::MAX_BAR, needed: true) ?? '';
            // A newer CUG may know more kinds. Where the bar is stays right all the same.
            $bar->kind = BarKind::tryFrom($part->text('kind', 'bar.kind', 20) ?? '') ?? BarKind::FlyBar;
            $far = VenueFileReader::MAX_REACH / 1000;
            $high = VenueFileReader::MAX_HEIGHT / 1000;
            foreach (['distance' => [-$far, $far], 'offset' => [-$far, $far], 'length' => [0.001, $far], 'height' => [-$high, $high]] as $field => [$from, $to]) {
                $metres = $part->number($field, 'bar.'.$field, $from, $to);
                $bar->{$field} = null === $metres ? null : (int) round($metres * 1000);
            }
            // Whole degrees. A file from elsewhere may say 90.0.
            $angle = $part->number('angle', 'bar.angle', -90, 90);
            $bar->angle = null === $angle ? null : (int) round($angle);
            $bar->load = $part->whole('load', 'bar.load', Bar::MAX_LOAD);
            $space->adopt($part);
            // A head of a patch names its bar, so a name is there once. The first one stays.
            if ('' !== $bar->name && !isset($bars[Bar::key($bar->name)])) {
                $bars[Bar::key($bar->name)] = $bar;
            }
        }

        return array_values($bars);
    }

    private static function seatsIn(Section $section): int
    {
        try {
            return array_sum(array_map(static fn (Row $row): int => \count($row->seats()), $section->read()));
        } catch (InvalidRows) {
            // It may have been the last line, after all the work was done.
            return RowReader::MOST_SEATS;
        }
    }

    /**
     * @param list<string> $spaceIds
     *
     * @return list<EquipmentRecord>
     */
    private function equipment(Fields $venue, array $spaceIds): array
    {
        $equipment = [];
        $seen = [];
        foreach ($venue->objects('equipment', 'equipment.title', ExchangeFormat::MAX_PARTS) as $item) {
            $id = $this->partId($item, $seen);
            $spaceId = $item->id('space_id', 'equipment.space', needed: false);
            if (null !== $spaceId && !\in_array($spaceId, $spaceIds, true)) {
                $item->complain('equipment.space', 'unknown_space');
            }
            // A newer CUG may know more kinds. That is no reason to refuse the venue.
            $kind = EquipmentKind::tryFrom($item->text('kind', 'equipment.kind', 40) ?? '');
            $category = $item->text('category', 'equipment.category', 80, needed: true);
            $equipment[] = new EquipmentRecord(
                $id,
                $spaceId,
                $kind,
                $category === $kind?->value ? null : $category,
                $item->text('manufacturer', 'equipment.manufacturer', 120),
                $item->text('model', 'equipment.model', 160, needed: true) ?? '',
                $item->whole('quantity', 'equipment.quantity', 100000, needed: true) ?? 0,
                $item->text('location', 'equipment.location', 160),
                $item->choice('condition', 'equipment.condition', EquipmentCondition::class) ?? EquipmentCondition::Unknown,
                $item->text('remarks', 'equipment.remarks'),
            );
            $venue->adopt($item);
        }

        return $equipment;
    }

    /** @return list<LinkRecord> */
    private function links(Fields $venue): array
    {
        $links = [];
        foreach ($venue->objects('links', 'link.plural', ExchangeFormat::MAX_PARTS) as $link) {
            $url = $link->url('url', 'link.url', 2000, needed: true) ?? '';
            $format = $link->text('format', 'link.format', 20);
            // The address is what makes it the same link, so a second one adds nothing.
            $links[$url] ??= new LinkRecord(
                $link->text('title', 'link.title', 200, needed: true) ?? '',
                $url,
                $link->choice('kind', 'link.kind', LinkKind::class, needed: true) ?? LinkKind::Other,
                null === $format ? null : mb_strtolower($format),
            );
            $venue->adopt($link);
        }

        return array_values($links);
    }

    /** @param array<string, true> $seen */
    private function partId(Fields $part, array &$seen): string
    {
        $id = $part->id('id') ?? '';
        if ('' !== $id && isset($seen[$id])) {
            $part->complain('import.field.id', 'repeated');
        }
        $seen[$id] = true;

        return $id;
    }
}
