<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\EquipmentItem;
use App\Entity\Scope;
use App\Entity\SeatingPlan;
use App\Entity\User;
use App\Entity\Venue;
use App\Repository\EquipmentItemRepository;
use App\Repository\SeatingPlanRepository;
use App\Repository\VenueOriginRepository;
use App\Repository\VenueRepository;
use App\Security\Permission;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Compares a file with what is here, and changes nothing. It looks only among the venues that the user can see:
 * a venue that somebody keeps to themselves looks the same as one that doesn't exist.
 */
final readonly class ImportPlanner
{
    private const int MOST_CANDIDATES = 3;

    public function __construct(
        private VenueRepository $venues,
        private VenueOriginRepository $origins,
        private EquipmentItemRepository $equipment,
        private SeatingPlanRepository $seating,
        private VenueComparer $comparer,
        private InstallationId $installation,
        private ValidatorInterface $validator,
        private Security $security,
    ) {
    }

    /** @param Scope $scope who would keep the new ones */
    public function plan(ExchangeFile $file, User $user, Scope $scope): ImportPlan
    {
        $here = $this->installation->get();
        $visible = $this->venues->findComparable($user);
        $similar = new SimilarVenues($visible);
        $byIdentity = [];
        // What was exported here comes back under its own id.
        foreach ($visible as $venue) {
            $byIdentity[Identity::keyOf($here, $venue['id'])][] = $venue['id'];
        }
        foreach ($this->origins->findVisible($this->recordIds($file), $user) as $origin) {
            $byIdentity[Identity::keyOf($origin['source'], $origin['record'])][] = $origin['venue'];
        }

        /** @var array<int, array<string, bool>> $matches whether each is known for sure */
        $matches = [];
        foreach ($file->venues as $record) {
            $ids = [];
            // The newest name first: it is the one this file goes by.
            foreach (array_reverse($record->identities) as $identity) {
                $ids += array_fill_keys($byIdentity[$identity->key()] ?? [], true);
            }
            $ids += array_fill_keys($similar->to($record->name, $record->city, $record->latitude, $record->longitude), false);
            $matches[$record->number] = \array_slice($ids, 0, self::MOST_CANDIDATES);
        }

        $found = $this->venues->findComplete(array_values(array_unique(array_merge(...array_map(array_keys(...), $matches)))));
        $equipment = $this->equipment->findOfVenues(array_values($found));
        $seating = $this->seating->findOfVenues(array_values($found));
        $planned = [];
        foreach ($file->venues as $record) {
            $candidates = [];
            if ([] === $record->problems) {
                foreach ($matches[$record->number] as $id => $known) {
                    if (isset($found[$id])) {
                        $candidates[] = $this->candidate($record, $found[$id], $equipment[$id] ?? [], $seating[$id] ?? [], $known, $here);
                    }
                }
                // Of two that are equally likely, the one that the user can do something about.
                usort($candidates, static fn (Candidate $a, Candidate $b): int => [$b->known, null !== $b->comparison] <=> [$a->known, null !== $a->comparison]);
            }
            $planned[] = $this->planned($record, $candidates, $user, $scope);
        }

        return new ImportPlan($file, $planned);
    }

    /** @param list<Candidate> $candidates */
    private function planned(VenueRecord $record, array $candidates, User $user, Scope $scope): PlannedVenue
    {
        if ([] !== $record->problems) {
            return new PlannedVenue($record, $record->problems, [], null, null);
        }
        $new = $this->comparer->blank(new Venue($user, $scope));
        $facts = $this->comparer->compare($record, $new, [], [], []);
        $facts->apply();
        $problems = $this->validate($new, $facts);

        return new PlannedVenue($record, $problems, [] === $problems ? $candidates : [], $new, $facts);
    }

    /**
     * @param list<EquipmentItem> $equipment
     * @param list<SeatingPlan>   $seating
     */
    private function candidate(VenueRecord $record, Venue $venue, array $equipment, array $seating, bool $known, string $here): Candidate
    {
        if (!$this->security->isGranted(Permission::EDIT, $venue)) {
            return new Candidate($venue, $known, null);
        }
        $own = $record->own();
        $parts = $venue->getOrigin($own->sourceUuid(), $own->recordUuid())?->getParts() ?? [];
        if ($own->sourceId === $here) {
            // Our own file: their ids are ours.
            foreach ([...$venue->getSpaces(), ...$equipment, ...$seating] as $part) {
                $parts[$part->getId()->toRfc4122()] = $part->getId()->toRfc4122();
            }
        } elseif (array_any($record->identities, static fn (Identity $identity): bool => $identity->sourceId === $here && $identity->recordId === $venue->getId()->toRfc4122())) {
            // It was read here, and some of its parts may still have our ids. Only those: the others may go by their name.
            $theirs = array_flip($record->partIds());
            foreach ([...$venue->getSpaces(), ...$equipment, ...$seating] as $part) {
                $id = $part->getId()->toRfc4122();
                if (isset($theirs[$id])) {
                    $parts[$id] = $id;
                }
            }
        }
        $comparison = $this->comparer->compare($record, $venue, $equipment, $seating, $parts);
        $comparison->add($this->provenance($record, $venue));

        return new Candidate($venue, $known, $comparison);
    }

    /** What the source says about its facts may change without the facts. Shows the first thing that is different. */
    private function provenance(VenueRecord $record, Venue $venue): ?Change
    {
        foreach ($record->identities as $identity) {
            $origin = $venue->getOrigin($identity->sourceUuid(), $identity->recordUuid());
            // Without facts from there, there is nothing to say about them.
            if (null === $origin?->getImportedAt()) {
                continue;
            }
            foreach ([
                ['origin.confidence', $origin->getConfidence()?->value, $identity->confidence?->value, Change::CONFIDENCE],
                ['origin.notes', $origin->getNotes(), $identity->notes, Change::TEXT],
                ['origin.checked_on', $origin->getCheckedOn()?->format('Y-m-d'), $identity->checkedOn?->format('Y-m-d'), Change::DAY],
                ['origin.sources', implode("\n", $origin->getSources()), implode("\n", $identity->sources), Change::TEXT],
            ] as [$label, $before, $after, $type]) {
                if (null !== $after && '' !== $after && $before !== $after) {
                    return new Change('provenance', $label, '' === $before ? null : $before, $after, static function (): void {
                        // VenueImporter writes it down with everything else about the source.
                    }, $identity->sourceName, $type);
                }
            }
        }

        return null;
    }

    /** @return list<Problem> what the entities themselves object to */
    private function validate(Venue $venue, Comparison $facts): array
    {
        $problems = [];
        foreach ([
            ['venue', [$venue]],
            ['space', array_values($venue->getSpaces()->toArray())],
            ['equipment', $facts->newEquipment()],
            ['seating', $facts->newSeating()],
            ['seating', array_merge(...array_map(static fn (SeatingPlan $plan): array => $plan->getSections(), $facts->newSeating()))],
            ['link', array_values($venue->getLinks()->toArray())],
        ] as [$group, $entities]) {
            foreach ($entities as $index => $entity) {
                foreach ($this->validator->validate($entity) as $violation) {
                    $field = strtolower((string) preg_replace('/[A-Z]/', '_$0', $violation->getPropertyPath()));
                    $problems[] = new Problem($group.'.'.$field, (string) $violation->getMessage(), position: 'venue' === $group ? null : $index + 1);
                }
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private function recordIds(ExchangeFile $file): array
    {
        $ids = [];
        foreach ($file->venues as $record) {
            foreach ([] === $record->problems ? $record->identities : [] as $identity) {
                $ids[$identity->recordId] = true;
            }
        }

        return array_map(strval(...), array_keys($ids));
    }
}
