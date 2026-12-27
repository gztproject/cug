<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Contract\Archivable;
use App\Entity\Contract\Scoped;
use App\Entity\EquipmentItem;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Entity\VenueContact;
use App\Entity\VenueFeedback;
use App\Security\Permission;
use App\Security\ScopePolicy;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, Scoped|Space|EquipmentItem|VenueContact|VenueFeedback> */
final class RecordVoter extends Voter
{
    public function __construct(private readonly ScopePolicy $policy)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [Permission::VIEW, Permission::EDIT, Permission::CONTRIBUTE, Permission::DELETE], true)
            && ($subject instanceof Scoped
                || $subject instanceof Space
                || $subject instanceof EquipmentItem
                || $subject instanceof VenueContact
                || $subject instanceof VenueFeedback);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        // A contact at a venue takes both: seeing the venue, and rights on the contact.
        if ($subject instanceof VenueContact) {
            $contact = $subject->getContact();

            return null !== $contact
                && $this->policy->canView($subject->getVenue(), $user)
                && $this->decide($attribute, $contact, $user);
        }

        // Spaces, equipment and feedback are part of their venue.
        return $this->decide($attribute, $subject instanceof Scoped ? $subject : $subject->getVenue(), $user);
    }

    private function decide(string $attribute, Scoped $record, User $user): bool
    {
        return match ($attribute) {
            Permission::VIEW => $this->policy->canView($record, $user),
            Permission::EDIT => $this->policy->canEdit($record, $user),
            Permission::DELETE => $this->policy->canDelete($record, $user),
            Permission::CONTRIBUTE => $record instanceof Venue
                && $this->policy->canView($record, $user)
                && !($record instanceof Archivable && $record->isArchived()),
            default => false,
        };
    }
}
