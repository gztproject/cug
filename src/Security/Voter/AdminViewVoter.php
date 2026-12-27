<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use App\Security\AdminView;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, mixed> */
final class AdminViewVoter extends Voter
{
    public function __construct(private readonly AdminView $adminView)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return AdminView::ATTRIBUTE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $this->adminView->isOn($user);
    }
}
