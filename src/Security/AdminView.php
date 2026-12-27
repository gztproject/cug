<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Administrators of the site see and do what anybody else in their crews does, until they switch
 * to this view. It lasts until they switch back or sign out, and never applies to apps.
 *
 * It opens every crew's members, the claims to venues, permanent deletion and /admin. What another
 * crew keeps to itself stays hidden even here.
 */
final readonly class AdminView
{
    /** For is_granted() and #[IsGranted]. */
    public const string ATTRIBUTE = 'ADMIN_VIEW';
    private const string SESSION_KEY = 'admin_view';

    public function __construct(
        private Security $security,
        private RequestStack $requests,
    ) {
    }

    public function isOn(?User $user = null): bool
    {
        $user ??= $this->security->getUser();
        $request = $this->requests->getMainRequest();

        return $user instanceof User
            && $user->isAdmin()
            // Without a cookie there is nothing to read, and apps never send one.
            && true === $request?->hasPreviousSession()
            && true === $request->getSession()->get(self::SESSION_KEY);
    }

    public function switch(bool $on): void
    {
        $session = $this->requests->getSession();
        $on ? $session->set(self::SESSION_KEY, true) : $session->remove(self::SESSION_KEY);
    }
}
