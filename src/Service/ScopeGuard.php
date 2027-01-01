<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contract\Scoped;
use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\Show;
use App\Entity\Venue;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Security\ScopePolicy;

/**
 * Other crews may keep contacts, files, patches and performances of their own at a shared venue, and
 * contacts and files at a shared show. Making it private would lock them out of those, so that
 * is refused while there are any.
 */
final readonly class ScopeGuard
{
    public function __construct(
        private AttachmentRepository $attachments,
        private ContactRepository $contacts,
        private PatchRepository $patches,
        private PerformanceRepository $performances,
        private ScopePolicy $policy,
    ) {
    }

    /** @param Scope $before what the scope was until now; whoever didn't see the place then has nothing to lose */
    public function allows(Venue|Show $place, Scope $before): bool
    {
        foreach ($this->recordsAt($place) as $record) {
            if ($this->policy->keeperSees($record, $before, $place->getOwner())
                && !$this->policy->keeperSees($record, $place->getScope(), $place->getOwner())) {
                return false;
            }
        }

        return true;
    }

    /** Whether everybody who keeps the show sees every venue where it played. Elsewhere they would lose sight of its performances. */
    public function seesItsVenues(Show $show): bool
    {
        return array_all($this->performances->findBy(['show' => $show]), function (Performance $performance) use ($show): bool {
            $venue = $performance->getVenue();

            return null === $venue || $this->policy->keeperSees($show, $venue->getScope(), $venue->getOwner());
        });
    }

    /** @return iterable<Scoped> */
    private function recordsAt(Venue|Show $place): iterable
    {
        yield from $this->attachments->findAllUnder($place);
        foreach ($this->contacts->findAllAt($place) as $link) {
            if (null !== $link->getContact()) {
                yield $link->getContact();
            }
        }
        if ($place instanceof Venue) {
            yield from $this->patches->findAllUnder($place);
            foreach ($this->performances->findAllAt($place) as $performance) {
                yield $performance->getShow();
            }
        }
    }
}
