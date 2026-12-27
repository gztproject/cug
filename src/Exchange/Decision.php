<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

/** What the user wants done with one venue in the file. */
final readonly class Decision
{
    /**
     * @param ?string      $venueId the venue here, for an update or a link
     * @param list<string> $keys    which changes to take over
     * @param ?string      $seen    PlannedVenue::fingerprint() of what the user was looking at
     */
    public function __construct(
        public Action $action,
        public ?string $venueId = null,
        public array $keys = [],
        public ?string $seen = null,
    ) {
    }

    /** Whether this is something that the preview offered, and still does. */
    public function fits(PlannedVenue $planned): bool
    {
        if (Action::Skip === $this->action) {
            return true;
        }
        if ([] !== $planned->problems || (null !== $this->seen && $this->seen !== $planned->fingerprint())) {
            return false;
        }
        if (Action::Create === $this->action) {
            return true;
        }
        $candidate = $planned->candidate($this->venueId ?? '');

        return null !== $candidate?->comparison && [] === array_diff($this->keys, array_keys($candidate->changes()));
    }
}
