<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Api\Presenter;
use App\Entity\EquipmentItem;
use App\Entity\SeatingPlan;
use App\Entity\Space;
use App\Entity\Venue;
use App\Entity\VenueLink;
use App\Entity\VenueOrigin;
use App\Repository\EquipmentItemRepository;
use App\Repository\SeatingPlanRepository;
use App\Repository\VenueRepository;
use App\Seating\Section;
use App\Stage\Bar;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Writes venues into an exchange file. Only what describes the venue itself goes in: no contacts, shows, files or
 * feedback, and nothing about who keeps or sees it here. Whether the user may see the venues is for the caller to check.
 */
final readonly class VenueExporter
{
    public function __construct(
        private VenueRepository $venues,
        private EquipmentItemRepository $equipment,
        private SeatingPlanRepository $seating,
        private InstallationId $installation,
        private ClockInterface $clock,
        #[Autowire('%env(SITE_NAME)%')]
        private string $siteName,
    ) {
    }

    /**
     * @param list<Venue> $venues
     *
     * @throws InvalidExchangeFile when it is more than anybody could import
     */
    public function export(array $venues): string
    {
        if (\count($venues) > ExchangeFormat::MAX_VENUES) {
            throw new InvalidExchangeFile('import.refused.too_many', ['limit' => ExchangeFormat::MAX_VENUES]);
        }
        $complete = $this->venues->findComplete(array_map(static fn (Venue $venue): string => $venue->getId()->toRfc4122(), $venues));
        $equipment = $this->equipment->findOfVenues($venues);
        $seating = $this->seating->findOfVenues($venues);
        $data = [
            'format' => ExchangeFormat::NAME,
            'version' => ExchangeFormat::VERSION,
            'exported_at' => Presenter::time($this->clock->now()),
            'source' => ['id' => $this->installation->get(), 'name' => self::clean($this->siteName) ?? 'CUG'],
            'venues' => [],
        ];
        $parts = 0;
        $seats = 0;
        foreach ($venues as $venue) {
            $id = $venue->getId()->toRfc4122();
            $one = $this->venue($complete[$id] ?? $venue, self::active($equipment[$id] ?? []), $plans = self::active($seating[$id] ?? []));
            $parts += \count($one['spaces']) + \count($one['equipment']) + \count($one['links']) + \count($plans);
            $seats += array_sum(array_map(static fn (SeatingPlan $plan): int => $plan->getLayout()->count(), $plans));
            $data['venues'][] = $one;
        }
        if ($parts > ExchangeFormat::MAX_PARTS) {
            throw new InvalidExchangeFile('import.refused.too_many_parts', ['limit' => ExchangeFormat::MAX_PARTS]);
        }
        if ($seats > ExchangeFormat::MAX_SEATS) {
            throw new InvalidExchangeFile('import.refused.too_many_seats', ['limit' => ExchangeFormat::MAX_SEATS]);
        }
        $json = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)."\n";
        if (\strlen($json) > ExchangeFormat::MAX_BYTES) {
            throw new InvalidExchangeFile('import.refused.too_large', ['size' => intdiv(ExchangeFormat::MAX_BYTES, 1_000_000)]);
        }

        return $json;
    }

    /** @return array<string, mixed> one venue, the way it would be in a file */
    public function describe(Venue $venue): array
    {
        $id = $venue->getId()->toRfc4122();

        return $this->venue(
            $this->venues->findComplete([$id])[$id] ?? $venue,
            self::active($this->equipment->findOfVenues([$venue])[$id] ?? []),
            self::active($this->seating->findOfVenues([$venue])[$id] ?? []),
        );
    }

    /**
     * @template T of EquipmentItem|SeatingPlan
     *
     * @param list<T> $items
     *
     * @return list<T>
     */
    private static function active(array $items): array
    {
        return array_values(array_filter($items, static fn (EquipmentItem|SeatingPlan $item): bool => !$item->isArchived()));
    }

    /**
     * @param list<EquipmentItem> $equipment
     * @param list<SeatingPlan>   $seating
     *
     * @return array{spaces: list<array<string, mixed>>, equipment: list<array<string, mixed>>, links: list<array<string, mixed>>}&array<string, mixed>
     */
    private function venue(Venue $venue, array $equipment, array $seating): array
    {
        return [
            'id' => $venue->getId()->toRfc4122(),
            'updated_at' => Presenter::time($venue->getUpdatedAt()),
            'name' => self::clean($venue->getName()),
            'address' => self::clean($venue->getAddress()),
            'postal_code' => self::clean($venue->getPostalCode()),
            'city' => self::clean($venue->getCity()),
            'country' => $venue->getCountry(),
            'latitude' => $venue->getLatitude(),
            'longitude' => $venue->getLongitude(),
            'website' => $venue->getWebsite(),
            'phone' => self::clean($venue->getPhone()),
            'email' => self::clean($venue->getEmail()),
            'access' => self::clean($venue->getAccess()),
            'remarks' => self::clean($venue->getRemarks()),
            'spaces' => array_map(static fn (Space $space): array => self::space($space, array_values(array_filter($seating, static fn (SeatingPlan $plan): bool => $plan->getSpace() === $space))), $venue->getActiveSpaces()),
            'equipment' => array_map(self::item(...), $equipment),
            'links' => array_map(self::link(...), array_values($venue->getLinks()->toArray())),
            // The oldest first. Past the limit the newest go, because the first ones say where it all began.
            'origins' => array_map(self::origin(...), \array_slice(array_values($venue->getOrigins()->toArray()), 0, ExchangeFormat::MAX_ORIGINS)),
        ];
    }

    /**
     * @param list<SeatingPlan> $seating
     *
     * @return array<string, mixed>
     */
    private static function space(Space $space, array $seating): array
    {
        return [
            'id' => $space->getId()->toRfc4122(),
            'name' => self::clean($space->getName()),
            'stage_width' => self::metres($space->getStageWidth()),
            'stage_depth' => self::metres($space->getStageDepth()),
            'stage_height' => self::metres($space->getStageHeight()),
            'capacity' => $space->getCapacity(),
            'power' => self::clean($space->getPower()),
            'dmx_points' => self::clean($space->getDmxPoints()),
            'rigging' => self::clean($space->getRigging()),
            'remarks' => self::clean($space->getRemarks()),
            'seating' => array_map(self::seating(...), $seating),
            'bars' => array_map(static fn (Bar $bar): array => [...$bar->toMetres(), 'name' => self::clean($bar->name)], $space->getBars()),
        ];
    }

    /** @return array<string, mixed> */
    private static function seating(SeatingPlan $plan): array
    {
        return [
            'id' => $plan->getId()->toRfc4122(),
            'name' => self::clean($plan->getName()),
            'remarks' => self::clean($plan->getRemarks()),
            'sections' => array_map(static fn (Section $section): array => array_map(self::clean(...), $section->toArray()), $plan->getSections()),
        ];
    }

    /** @return array<string, mixed> */
    private static function item(EquipmentItem $item): array
    {
        $space = $item->getSpace();

        return [
            'id' => $item->getId()->toRfc4122(),
            'space_id' => null === $space || $space->isArchived() ? null : $space->getId()->toRfc4122(),
            'kind' => $item->getKind()?->value,
            // The format has always asked for this one, so it is never empty.
            'category' => self::clean($item->getCategory()) ?? $item->getKind()->value ?? '-',
            'manufacturer' => self::clean($item->getManufacturer()),
            'model' => self::clean($item->getModel()),
            'quantity' => $item->getQuantity(),
            'location' => self::clean($item->getLocation()),
            'condition' => $item->getCondition()->value,
            'remarks' => self::clean($item->getRemarks()),
        ];
    }

    /** @return array<string, mixed> */
    private static function link(VenueLink $link): array
    {
        return ['title' => self::clean($link->getTitle()), 'url' => $link->getUrl(), 'kind' => $link->getKind()->value, 'format' => self::clean($link->getFormat())];
    }

    /** @return array<string, mixed> */
    private static function origin(VenueOrigin $origin): array
    {
        return [
            'source_id' => $origin->getSourceId()->toRfc4122(),
            'source_name' => $origin->getSourceName(),
            'id' => $origin->getRecordId()->toRfc4122(),
            'provenance' => null === $origin->getImportedAt() ? null : [
                'confidence' => $origin->getConfidence()?->value,
                'checked_on' => $origin->getCheckedOn()?->format('Y-m-d'),
                'notes' => $origin->getNotes(),
                'sources' => $origin->getSources(),
            ],
        ];
    }

    /** Without the few characters that the other side would refuse, and with the line ends that it would make. */
    private static function clean(?string $text): ?string
    {
        return null === $text ? null : preg_replace(ExchangeFormat::FORBIDDEN, '', str_replace(["\r\n", "\r"], "\n", $text));
    }

    private static function metres(?string $length): ?float
    {
        return null === $length ? null : (float) $length;
    }
}
