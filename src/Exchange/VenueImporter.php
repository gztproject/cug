<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\Scope;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueImport;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Carries out what was decided about each venue in a file, all of it or nothing. The site and the console both use it. */
final readonly class VenueImporter
{
    /** Any number, as long as nothing else locks the same one. */
    private const int LOCK = 20261227;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ImportPlanner $planner,
        private InstallationId $installation,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Imports wait for each other, and each looks again at what is here once it is its turn. So the same file
     * sent twice at once doesn't make anything twice.
     *
     * @param \Closure(ImportPlan): array<int, Decision> $decide  by the number of the record; the ones left out are skipped
     * @param ?VenueImport                               $waiting the upload this comes from, which goes once it is saved
     *
     * @return ?ImportResult null when that upload has been saved already
     */
    public function import(ExchangeFile $file, User $user, Scope $scope, \Closure $decide, ?VenueImport $waiting = null): ?ImportResult
    {
        if ((null !== $scope->crew && !$user->isEditorOf($scope->crew)) || ($scope->everyone && !$user->mayShareWithEveryone())) {
            throw new \DomainException('This user may not add venues there.');
        }

        return $this->entityManager->wrapInTransaction(function () use ($file, $user, $scope, $decide, $waiting): ?ImportResult {
            $connection = $this->entityManager->getConnection();
            $connection->executeStatement('SELECT pg_advisory_xact_lock(?)', [self::LOCK]);
            $waitingId = $waiting?->getId()->toRfc4122();
            if (null !== $waitingId && false === $connection->fetchOne('SELECT 1 FROM venue_import WHERE id = ?', [$waitingId])) {
                return null;
            }
            $plan = $this->planner->plan($file, $user, $scope);
            $decisions = $decide($plan);
            $rejected = $this->rejected($plan, $decisions);
            if ([] !== $rejected) {
                return new ImportResult($plan, rejected: $rejected);
            }

            $done = [];
            foreach ($plan->venues as $planned) {
                $decision = $decisions[$planned->record->number] ?? new Decision(Action::Skip);
                [$action, $venue] = $this->carryOut($planned, $decision);
                if (null !== $venue) {
                    $done[$action->value][] = $venue;
                }
            }
            if (null !== $waitingId) {
                $connection->executeStatement('DELETE FROM venue_import WHERE id = ?', [$waitingId]);
            }

            return new ImportResult($plan, $done);
        });
    }

    /**
     * @param array<int, Decision> $decisions
     *
     * @return list<int>
     */
    private function rejected(ImportPlan $plan, array $decisions): array
    {
        $rejected = [];
        $taken = [];
        foreach ($plan->venues as $planned) {
            $number = $planned->record->number;
            $decision = $decisions[$number] ?? null;
            if (null === $decision) {
                continue;
            }
            // Two records can't both be the same venue here.
            if (!$decision->fits($planned) || isset($taken[$decision->venueId ?? ''])) {
                $rejected[] = $number;
            }
            if (null !== $decision->venueId) {
                $taken[$decision->venueId] = true;
            }
        }

        return $rejected;
    }

    /** @return array{Action, ?Venue} */
    private function carryOut(PlannedVenue $planned, Decision $decision): array
    {
        if (Action::Create === $decision->action && null !== $planned->new && null !== $planned->facts) {
            $this->entityManager->persist($planned->new);
            $this->save($planned->record, $planned->new, $planned->facts, true);

            return [Action::Create, $planned->new];
        }
        $candidate = null === $decision->venueId ? null : $planned->candidate($decision->venueId);
        if (null === $candidate?->comparison || Action::Skip === $decision->action) {
            return [Action::Skip, null];
        }
        $keys = Action::Update === $decision->action ? $decision->keys : [];
        $candidate->comparison->apply($keys);
        $this->save($planned->record, $candidate->venue, $candidate->comparison, [] !== $keys);

        return [[] === $keys ? Action::Link : Action::Update, $candidate->venue];
    }

    private function save(VenueRecord $record, Venue $venue, Comparison $comparison, bool $withFacts): void
    {
        foreach ([...$comparison->newEquipment(), ...$comparison->newSeating()] as $item) {
            $this->entityManager->persist($item);
        }
        $here = $this->installation->get();
        foreach ($record->identities as $identity) {
            if ($identity->sourceId === $here && $identity->recordId === $venue->getId()->toRfc4122()) {
                continue;
            }
            $origin = $venue->originFrom($identity->sourceUuid(), $identity->recordUuid());
            $origin->setSourceName($identity->sourceName);
            if ($withFacts) {
                $origin->describe($identity->confidence, $identity->checkedOn, $identity->notes, $identity->sources, $this->clock->now());
            }
            if ($identity === $record->own()) {
                $origin->setParts([...$origin->getParts(), ...$comparison->parts()]);
            }
        }
    }
}
