<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Crew;
use App\Entity\CrewMembership;
use App\Entity\Invitation;
use App\Entity\User;
use App\Entity\VenueClaim;
use App\Security\AdminView;
use App\Security\Permission;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Members see who else is in their crew. Its administrators, and administrators of the site in
 * their view, also look after who is.
 *
 * @extends Voter<string, Crew|CrewMembership|Invitation|VenueClaim>
 */
final class CrewVoter extends Voter
{
    public function __construct(private readonly AdminView $adminView)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [Permission::VIEW, Permission::MANAGE], true)
            && ($subject instanceof Crew || $subject instanceof CrewMembership || $subject instanceof Invitation || $subject instanceof VenueClaim);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        $crew = $subject instanceof Crew ? $subject : $subject->getCrew();
        if (!$user instanceof User) {
            return false;
        }

        return $this->adminView->isOn($user)
            || (Permission::VIEW === $attribute ? $user->isMemberOf($crew) : $user->isAdministratorOf($crew));
    }
}
