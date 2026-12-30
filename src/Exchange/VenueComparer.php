<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\EquipmentItem;
use App\Entity\SeatingPlan;
use App\Entity\Space;
use App\Entity\Venue;
use App\Entity\VenueLink;
use App\Enum\EquipmentCondition;
use App\Enum\SeatingSide;
use App\Seating\Section;
use App\Stage\Bar;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Works out what a record from a file would change about a venue. What the file doesn't know is never a
 * change, so nothing gets erased. A new venue is the same thing: a comparison with an empty one.
 */
final readonly class VenueComparer
{
    /** The label of a change that adds a piece of equipment. */
    public const string NEW_EQUIPMENT = 'import.new_equipment';

    public function __construct(private TranslatorInterface $translator)
    {
    }

    /**
     * @param list<EquipmentItem>   $equipment all of the venue's, also archived
     * @param list<SeatingPlan>     $seating   the same
     * @param array<string, string> $known     which part of ours each of theirs is, from last time
     */
    public function compare(VenueRecord $record, Venue $venue, array $equipment, array $seating, array $known): Comparison
    {
        $comparison = new Comparison();
        $location = null === $record->latitude || null === $record->longitude ? null : self::location($record->latitude, $record->longitude);
        foreach ([
            self::text('name', 'venue.name', $venue->getName(), $record->name, static fn (string $value) => $venue->setName($value)),
            self::text('address', 'venue.address', $venue->getAddress(), $record->address, static fn (string $value) => $venue->setAddress($value)),
            self::text('postal_code', 'venue.postal_code', $venue->getPostalCode(), $record->postalCode, static fn (string $value) => $venue->setPostalCode($value)),
            self::text('city', 'venue.city', $venue->getCity(), $record->city, static fn (string $value) => $venue->setCity($value)),
            self::text('country', 'venue.country', $venue->getCountry(), $record->country, static fn (string $value) => $venue->setCountry($value), type: Change::COUNTRY),
            self::text(
                'location',
                'map.location',
                null === $venue->getLatitude() ? null : self::location($venue->getLatitude(), $venue->getLongitude() ?? 0.0),
                $location,
                static fn () => $venue->setLatitude($record->latitude)->setLongitude($record->longitude),
            ),
            self::text('website', 'venue.website', $venue->getWebsite(), $record->website, static fn (string $value) => $venue->setWebsite($value)),
            self::text('phone', 'venue.phone', $venue->getPhone(), $record->phone, static fn (string $value) => $venue->setPhone($value)),
            self::text('email', 'venue.email', $venue->getEmail(), $record->email, static fn (string $value) => $venue->setEmail($value)),
            self::text('access', 'venue.access', $venue->getAccess(), $record->access, static fn (string $value) => $venue->setAccess($value)),
            self::text('remarks', 'venue.remarks', $venue->getRemarks(), $record->remarks, static fn (string $value) => $venue->setRemarks($value)),
        ] as $change) {
            $comparison->add($change);
        }
        $this->compareSpaces($comparison, $record, $venue, $seating, $known);
        $this->compareEquipment($comparison, $record->equipment, $venue, $equipment, $known);
        $this->compareLinks($comparison, $record, $venue);

        return $comparison;
    }

    /** An empty venue that this record fits into. */
    public function blank(Venue $venue): Venue
    {
        $venue->getActiveSpaces()[0]->setName($this->translator->trans('space.default_name'));

        return $venue;
    }

    /**
     * @param list<SeatingPlan>     $seating
     * @param array<string, string> $known
     */
    private function compareSpaces(Comparison $comparison, VenueRecord $record, Venue $venue, array $seating, array $known): void
    {
        $ours = [];
        foreach ($venue->getSpaces() as $space) {
            $ours[$space->getId()->toRfc4122()] = $space;
        }
        $free = array_diff_key($ours, array_flip($known));
        $isNew = '' === $venue->getName();
        foreach ($record->spaces as $index => $theirs) {
            $space = $ours[$known[$theirs->id] ?? ''] ?? null;
            if (null === $space) {
                $active = array_filter($free, static fn (Space $space): bool => !$space->isArchived());
                $space = null === $theirs->name ? null : array_find($active, static fn (Space $space): bool => SimilarVenues::plain($space->getName()) === SimilarVenues::plain($theirs->name));
                // The only one there is, on both sides, or the one that every new venue begins with.
                if (null === $space && 1 === \count($active) && (1 === \count($record->spaces) || ($isNew && 0 === $index))) {
                    $space = $active[array_key_first($active)];
                }
            }
            if (null !== $space) {
                unset($free[$space->getId()->toRfc4122()]);
                $comparison->isSpace($theirs->id, $space);
                // Somebody put it away here. The file doesn't bring it back.
                if (!$space->isArchived()) {
                    $context = \count($record->spaces) > 1 || $venue->hasSeveralSpaces() ? $space->getName() : null;
                    $comparison->add(self::text('space:'.$theirs->id.':name', 'space.name', $space->getName(), $theirs->name, static fn (string $value) => $space->setName($value), $context));
                    array_map($comparison->add(...), $this->spaceFacts($theirs, $space, $context));
                    $this->compareSeating($comparison, $theirs->seating, $space, $seating, $known);
                }
                continue;
            }
            $space = new Space($venue, $theirs->name ?? $this->translator->trans('import.space_number', ['number' => $index + 1]));
            $facts = [...$this->spaceFacts($theirs, $space), ...array_map(fn (SeatingRecord $plan): Change => $this->newSeating($comparison, $plan, $space), $theirs->seating)];
            $comparison->add(new Change('space:'.$theirs->id, 'import.new_space', null, $space->getName(), static function () use ($comparison, $venue, $theirs, $space, $facts): void {
                self::applyAll($facts);
                $venue->addSpace($space);
                $comparison->isSpace($theirs->id, $space);
            }, details: $facts));
        }
    }

    /** @return list<Change> */
    private function spaceFacts(SpaceRecord $theirs, Space $space, ?string $context = null): array
    {
        $key = 'space:'.$theirs->id.':';

        return array_values(array_filter([
            self::text($key.'stage_width', 'space.stage_width', self::metres($space->getStageWidth()), self::metres($theirs->stageWidth), static fn () => $space->setStageWidth($theirs->stageWidth), $context),
            self::text($key.'stage_depth', 'space.stage_depth', self::metres($space->getStageDepth()), self::metres($theirs->stageDepth), static fn () => $space->setStageDepth($theirs->stageDepth), $context),
            self::text($key.'stage_height', 'space.stage_height', self::metres($space->getStageHeight()), self::metres($theirs->stageHeight), static fn () => $space->setStageHeight($theirs->stageHeight), $context),
            self::text($key.'capacity', 'space.capacity', self::whole($space->getCapacity()), self::whole($theirs->capacity), static fn () => $space->setCapacity($theirs->capacity), $context),
            self::text($key.'power', 'space.power', $space->getPower(), $theirs->power, static fn (string $value) => $space->setPower($value), $context),
            self::text($key.'dmx_points', 'space.dmx_points', $space->getDmxPoints(), $theirs->dmxPoints, static fn (string $value) => $space->setDmxPoints($value), $context),
            self::text($key.'rigging', 'space.rigging', $space->getRigging(), $theirs->rigging, static fn (string $value) => $space->setRigging($value), $context),
            self::text($key.'remarks', 'space.remarks', $space->getRemarks(), $theirs->remarks, static fn (string $value) => $space->setRemarks($value), $context),
            // As a whole, like a seating plan: the bars of a house are measured together.
            self::text($key.'bars', 'bar.title', $this->bars($space->getBars()), $this->bars($theirs->bars), static fn () => $space->setBars($theirs->bars), $context),
        ]));
    }

    /**
     * One line for each bar, as the page of a venue says it.
     *
     * @param list<Bar> $bars
     */
    private function bars(array $bars): string
    {
        // In the order in which a space keeps them, so that the same bars always read the same.
        usort($bars, static fn (Bar $a, Bar $b): int => [null === $a->distance, $a->distance] <=> [null === $b->distance, $b->distance]);
        $metres = static fn (int $millimetres): string => (string) self::metres((string) ($millimetres / 1000)).' m';

        return implode("\n", array_map(fn (Bar $bar): string => implode(', ', array_filter([
            $bar->name.': '.mb_strtolower($this->translator->trans($bar->kind->label())),
            null === $bar->distance ? null : mb_strtolower($this->translator->trans('bar.from_edge')).' '.$metres($bar->distance),
            null === $bar->offset || 0 === $bar->offset ? null : mb_strtolower($this->translator->trans('bar.from_centre')).' '.$metres(abs($bar->offset)).' '.$this->translator->trans($bar->offset < 0 ? 'bar.left' : 'bar.right'),
            null === $bar->length ? null : mb_strtolower($this->translator->trans('bar.length_short')).' '.$metres($bar->length),
            null === $bar->turn() ? null : mb_strtolower($this->translator->trans('bar.angle_short')).' '.$bar->turn().'°',
            null === $bar->height ? null : mb_strtolower($this->translator->trans('bar.height_short')).' '.$metres($bar->height),
            null === $bar->load ? null : $bar->load.' kg',
        ])), $bars));
    }

    /**
     * @param list<SeatingRecord>   $records
     * @param list<SeatingPlan>     $seating what the venue has, in all of its spaces
     * @param array<string, string> $known   which of our plans each of theirs is
     */
    private function compareSeating(Comparison $comparison, array $records, Space $space, array $seating, array $known): void
    {
        $taken = array_flip($known);
        $ours = [];
        $free = [];
        foreach ($seating as $plan) {
            if ($plan->getSpace() === $space) {
                $id = $plan->getId()->toRfc4122();
                $ours[$id] = $plan;
                if (!isset($taken[$id])) {
                    $free[SimilarVenues::plain($plan->getName())][] = $plan;
                }
            }
        }
        foreach ($records as $theirs) {
            $name = SimilarVenues::plain($theirs->name ?? '');
            $plan = $ours[$known[$theirs->id] ?? ''] ?? (isset($free[$name]) ? array_shift($free[$name]) : null);
            if (null === $plan) {
                $comparison->add($this->newSeating($comparison, $theirs, $space));
                continue;
            }
            $comparison->isPlan($theirs->id, $plan);
            if ($plan->isArchived()) {
                continue;
            }
            $key = 'seating:'.$theirs->id.':';
            $context = $plan->getName();
            $comparison->add(self::text($key.'name', 'seating.name', $plan->getName(), $theirs->name, static fn (string $value) => $plan->setName($value), $context));
            $comparison->add(self::text($key.'remarks', 'seating.remarks', $plan->getRemarks(), $theirs->remarks, static fn (string $value) => $plan->setRemarks($value), $context));
            $comparison->add(self::text($key.'sections', 'seating.sections', $this->rows($plan->getSections()), $this->rows($theirs->sections), static fn () => $plan->setSections($theirs->sections), $context));
        }
    }

    private function newSeating(Comparison $comparison, SeatingRecord $theirs, Space $space): Change
    {
        $name = $theirs->name ?? '';
        $what = implode(', ', array_filter([$name, implode(', ', array_map(static fn (Section $section): string => $section->name, $theirs->sections))]));

        return new Change('seating:'.$theirs->id, 'import.new_seating', null, $what, static function () use ($comparison, $theirs, $name, $space): void {
            $comparison->isPlan($theirs->id, new SeatingPlan($space)->setName($name)->setRemarks($theirs->remarks)->setSections($theirs->sections), new: true);
        });
    }

    /**
     * All of it as text, the way it was typed.
     *
     * @param list<Section> $sections
     */
    private function rows(array $sections): string
    {
        return implode("\n\n", array_map(fn (Section $section): string => implode("\n", array_filter([
            $section->name.(SeatingSide::Centre === $section->side ? '' : ' ('.$this->translator->trans('seating.side_'.$section->side->value).')'),
            trim($section->rows),
            '' === trim($section->accessible) ? '' : $this->translator->trans('seating.accessible').":\n".trim($section->accessible),
            '' === trim($section->restricted) ? '' : $this->translator->trans('seating.restricted').":\n".trim($section->restricted),
        ])), $sections));
    }

    /**
     * @param list<EquipmentRecord> $records
     * @param list<EquipmentItem>   $equipment what the venue has
     * @param array<string, string> $known     which of our items each of theirs is
     */
    public function compareEquipment(Comparison $comparison, array $records, Venue $venue, array $equipment, array $known): void
    {
        $ours = [];
        $free = [];
        $taken = array_flip($known);
        foreach ($equipment as $item) {
            $id = $item->getId()->toRfc4122();
            $ours[$id] = $item;
            if (!isset($taken[$id])) {
                $free[self::itemKey($item->getCategory() ?? $item->getKind()?->value, $item->getFullName())][] = $item;
            }
        }
        foreach ($records as $theirs) {
            $fullName = trim($theirs->manufacturer.' '.$theirs->model);
            $same = self::itemKey($theirs->category ?? $theirs->kind?->value, $fullName);
            $item = $ours[$known[$theirs->id] ?? ''] ?? (isset($free[$same]) ? array_shift($free[$same]) : null);
            if (null !== $item) {
                $comparison->isItem($theirs->id, $item);
                if (!$item->isArchived()) {
                    array_map($comparison->add(...), self::itemFacts($comparison, $theirs, $item, $item->getFullName()));
                }
                continue;
            }
            $item = new EquipmentItem($venue)->setCategory($theirs->category)->setManufacturer($theirs->manufacturer)->setModel($theirs->model)->setQuantity($theirs->quantity ?? 1);
            $facts = self::itemFacts($comparison, $theirs, $item);
            $comparison->add(new Change('equipment:'.$theirs->id, self::NEW_EQUIPMENT, null, \sprintf('%d × %s', $item->getQuantity(), implode(', ', array_filter([$fullName, $theirs->category]))), static function () use ($comparison, $theirs, $item, $facts): void {
                self::applyAll($facts);
                $item->setSpace($comparison->space($theirs->spaceId));
                $comparison->isItem($theirs->id, $item, new: true);
            }, details: $facts));
        }
    }

    /** @return list<Change> */
    private static function itemFacts(Comparison $comparison, EquipmentRecord $theirs, EquipmentItem $item, ?string $context = null): array
    {
        $key = 'equipment:'.$theirs->id.':';
        $facts = [
            self::text($key.'kind', 'equipment.kind', $item->getKind()?->value, $theirs->kind?->value, static fn () => $item->setKind($theirs->kind), $context, Change::EQUIPMENT_KIND),
            self::text($key.'category', 'equipment.category', $item->getCategory(), $theirs->category, static fn (string $value) => $item->setCategory($value), $context),
            self::text($key.'manufacturer', 'equipment.manufacturer', $item->getManufacturer(), $theirs->manufacturer, static fn (string $value) => $item->setManufacturer($value), $context),
            self::text($key.'model', 'equipment.model', $item->getModel(), $theirs->model, static fn (string $value) => $item->setModel($value), $context),
            self::text($key.'quantity', 'equipment.quantity', self::whole($item->getQuantity()), self::whole($theirs->quantity), static fn (string $value) => $item->setQuantity((int) $value), $context),
            self::text($key.'location', 'equipment.location', $item->getLocation(), $theirs->location, static fn (string $value) => $item->setLocation($value), $context),
            self::text(
                $key.'condition',
                'equipment.condition',
                EquipmentCondition::Unknown === $item->getCondition() ? null : $item->getCondition()->value,
                EquipmentCondition::Unknown === $theirs->condition ? null : $theirs->condition->value,
                static fn () => $item->setCondition($theirs->condition),
                $context,
                Change::CONDITION,
            ),
            self::text($key.'remarks', 'equipment.remarks', $item->getRemarks(), $theirs->remarks, static fn (string $value) => $item->setRemarks($value), $context),
        ];
        $space = $comparison->space($theirs->spaceId);
        if (null !== $space && !$space->isArchived()) {
            $facts[] = self::text($key.'space', 'equipment.space', $item->getSpace()?->getName(), $space->getName(), static fn () => $item->setSpace($space), $context);
        }

        return array_values(array_filter($facts));
    }

    private function compareLinks(Comparison $comparison, VenueRecord $record, Venue $venue): void
    {
        $ours = [];
        foreach ($venue->getLinks() as $link) {
            $ours[$link->getUrl()] ??= $link;
        }
        foreach ($record->links as $theirs) {
            $key = 'link:'.hash('xxh128', $theirs->url);
            $link = $ours[$theirs->url] ?? null;
            if (null !== $link) {
                $comparison->add(self::text($key.':title', 'link.title', $link->getTitle(), $theirs->title, static fn (string $value) => $link->setTitle($value), $link->getTitle()));
                $comparison->add(self::text($key.':kind', 'link.kind', $link->getKind()->value, $theirs->kind->value, static fn () => $link->setKind($theirs->kind), $link->getTitle(), Change::LINK_KIND));
                continue;
            }
            $comparison->add(new Change($key, 'import.new_link', null, $theirs->url, static function () use ($venue, $theirs): void {
                $venue->addLink(new VenueLink($venue)->setTitle($theirs->title)->setUrl($theirs->url)->setKind($theirs->kind)->setFormat($theirs->format));
            }, $theirs->title));
        }
    }

    /** @param \Closure(string): mixed $apply */
    private static function text(string $key, string $label, ?string $before, ?string $after, \Closure $apply, ?string $context = null, string $type = Change::TEXT): ?Change
    {
        $before = trim(str_replace(["\r\n", "\r"], "\n", $before ?? ''));
        if (null === $after || '' === $after || $before === $after) {
            return null;
        }

        return new Change($key, $label, '' === $before ? null : $before, $after, static function () use ($apply, $after): void {
            $apply($after);
        }, $context, $type);
    }

    /** @param list<Change> $changes */
    private static function applyAll(array $changes): void
    {
        foreach ($changes as $change) {
            ($change->apply)();
        }
    }

    private static function location(float $latitude, float $longitude): string
    {
        return \sprintf('%s, %s', round($latitude, 6), round($longitude, 6));
    }

    /** "12.50" and "12.5" are the same, and written as the reader's language does. */
    private static function metres(?string $length): ?string
    {
        if (null === $length) {
            return null;
        }
        $number = new \NumberFormatter(\Locale::getDefault(), \NumberFormatter::DECIMAL);
        $number->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return (string) $number->format((float) $length);
    }

    private static function whole(?int $number): ?string
    {
        return null === $number ? null : (string) $number;
    }

    private static function itemKey(?string $category, string $fullName): string
    {
        return SimilarVenues::plain($category ?? '').'/'.SimilarVenues::plain($fullName);
    }
}
