<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Contract\Scoped;
use App\Entity\Venue;
use App\Entity\VenueContact;
use App\Enum\Visibility;
use App\Repository\AttachmentRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Other crews may keep contacts and files of their own at a shared venue. Making the
 * venue private would lock them out of those, so that is refused while there are any.
 */
final readonly class VenueScopeGuard
{
    public function __construct(
        private AttachmentRepository $attachments,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function allows(Venue $venue): bool
    {
        if (Visibility::Everyone === $venue->getVisibility()) {
            return true;
        }

        foreach ($this->attachments->findAllAtVenue($venue) as $attachment) {
            if (!$this->keeperStillSees($venue, $attachment)) {
                return false;
            }
        }
        foreach ($this->entityManager->getRepository(VenueContact::class)->findBy(['venue' => $venue]) as $link) {
            $contact = $link->getContact();
            if (null !== $contact && !$this->keeperStillSees($venue, $contact)) {
                return false;
            }
        }

        return true;
    }

    private function keeperStillSees(Venue $venue, Scoped $record): bool
    {
        $venueCrew = $venue->getCrew();
        $recordCrew = $record->getCrew();

        if (null === $venueCrew) {
            return null === $recordCrew && $record->getOwner()->getId()->equals($venue->getOwner()->getId());
        }

        return null === $recordCrew
            ? $record->getOwner()->isMemberOf($venueCrew)
            : $recordCrew->getId()->equals($venueCrew->getId());
    }
}
