<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CrewRole;
use App\Security\AdminView;
use App\Security\Permission;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Venue> */
final class VenueOwnerVoter extends Voter
{
    public function __construct(private readonly AdminView $adminView)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [Permission::CLAIM, Permission::RELEASE], true) && $subject instanceof Venue;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $owner = $subject->getOwningCrew();
        if (Permission::RELEASE === $attribute) {
            return null !== $owner && ($user->isAdministratorOf($owner) || $this->adminView->isOn($user));
        }

        // Whoever decides has to be able to look at it, and administrators don't see private venues.
        return null === $owner
            && $subject->isVisibleToEveryone()
            && !$subject->isArchived()
            && [] !== $user->getCrews(CrewRole::Administrator);
    }
}
