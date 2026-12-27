<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contract\Scoped;
use App\Entity\Scope;
use App\Entity\Venue;
use App\Entity\VenueContact;
use App\Repository\AttachmentRepository;
use App\Security\ScopePolicy;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Other crews may keep contacts and files of their own at a shared venue. Making the
 * venue private would lock them out of those, so that is refused while there are any.
 */
final readonly class ScopeGuard
{
    public function __construct(
        private AttachmentRepository $attachments,
        private EntityManagerInterface $entityManager,
        private ScopePolicy $policy,
    ) {
    }

    /** @param Scope $before what the scope was until now; whoever didn't see the venue then has nothing to lose */
    public function allows(Venue $venue, Scope $before): bool
    {
        foreach ($this->recordsAt($venue) as $record) {
            if ($this->policy->keeperSees($record, $before, $venue->getOwner())
                && !$this->policy->keeperSees($record, $venue->getScope(), $venue->getOwner())) {
                return false;
            }
        }

        return true;
    }

    /** @return iterable<Scoped> */
    private function recordsAt(Venue $venue): iterable
    {
        yield from $this->attachments->findAllAtVenue($venue);
        foreach ($this->entityManager->getRepository(VenueContact::class)->findBy(['venue' => $venue]) as $link) {
            if (null !== $link->getContact()) {
                yield $link->getContact();
            }
        }
    }
}
