<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Entity\Venue;

/** One venue in the file, with what could be done about it. */
final readonly class PlannedVenue
{
    /**
     * @param list<Problem>   $problems   nothing can be done while there are any
     * @param list<Candidate> $candidates the most likely first
     * @param ?Venue          $new        what a new venue would be, before it is saved
     */
    public function __construct(
        public VenueRecord $record,
        public array $problems,
        public array $candidates,
        public ?Venue $new,
        public ?Comparison $facts,
    ) {
    }

    /** @return 'invalid'|'imported'|'similar'|'new' */
    public function status(): string
    {
        return match (true) {
            [] !== $this->problems => 'invalid',
            [] === $this->candidates => 'new',
            $this->candidates[0]->known => 'imported',
            default => 'similar',
        };
    }

    public function candidate(string $venueId): ?Candidate
    {
        return array_find($this->candidates, static fn (Candidate $candidate): bool => $candidate->id() === $venueId);
    }

    /** Changes when anything does that somebody saw before they decided. */
    public function fingerprint(): string
    {
        $seen = [$this->status()];
        foreach ($this->candidates as $candidate) {
            $seen[] = [
                $candidate->id(),
                null !== $candidate->comparison,
                array_map(static fn (Change $change): array => [$change->before, $change->after], $candidate->changes()),
            ];
        }

        return hash('xxh128', json_encode($seen, \JSON_THROW_ON_ERROR));
    }
}
