<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\ContactLink;
use App\Entity\Contract\Scoped;
use App\Entity\EquipmentItem;
use App\Entity\Performance;
use App\Entity\SeatingPlan;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueFeedback;
use App\Entity\VenueLink;
use App\Security\AdminView;
use App\Security\Permission;
use App\Security\ScopePolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Scoped|Space|SeatingPlan|EquipmentItem|Performance|ContactLink|VenueFeedback|VenueLink> */
final class RecordVoter extends Voter
{
    public function __construct(
        private readonly ScopePolicy $policy,
        private readonly AdminView $adminView,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [Permission::VIEW, Permission::EDIT, Permission::CONTRIBUTE, Permission::DELETE], true)
            && ($subject instanceof Scoped
                || $subject instanceof Space
                || $subject instanceof SeatingPlan
                || $subject instanceof EquipmentItem
                || $subject instanceof Performance
                || $subject instanceof ContactLink
                || $subject instanceof VenueFeedback
                || $subject instanceof VenueLink);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        // A contact somewhere takes both: seeing the place, and rights on the contact.
        if ($subject instanceof ContactLink) {
            $contact = $subject->getContact();

            return null !== $contact
                && $this->policy->canView($subject->getPlace(), $user)
                && $this->decide($attribute, $contact, $user);
        }

        // A performance is part of its show, but it also says something about the venue, if it is at one.
        if ($subject instanceof Performance) {
            $venue = $subject->getVenue();

            return (null === $venue || $this->policy->canView($venue, $user))
                && $this->decide($attribute, $subject->getShow(), $user)
                && !(Permission::CONTRIBUTE === $attribute && $subject->isArchived());
        }

        // Spaces, seating plans, equipment, links and feedback are part of their venue.
        return $this->decide($attribute, $subject instanceof Scoped ? $subject : $subject->getVenue(), $user);
    }

    private function decide(string $attribute, Scoped $record, User $user): bool
    {
        return match ($attribute) {
            Permission::VIEW => $this->policy->canView($record, $user),
            Permission::EDIT => $this->policy->canEdit($record, $user),
            Permission::DELETE => $this->policy->canDelete($record, $user, $this->adminView->isOn($user)),
            Permission::CONTRIBUTE => ($record instanceof Venue || $record instanceof Show)
                && $this->policy->canView($record, $user)
                && !$record->isArchived(),
            default => false,
        };
    }
}
