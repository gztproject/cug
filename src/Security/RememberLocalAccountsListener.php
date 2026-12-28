<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Doesn't keep accounts signed in whose rights come from the identity provider's groups, even if
 * they used a password this time. Those rights are read at sign-in only, so 30 days would be too long.
 *
 * Runs after the framework has read the tick, and before it sets the cookie.
 */
#[AsEventListener(priority: -48)]
final readonly class RememberLocalAccountsListener
{
    public function __invoke(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User && $user->isLinkedToOidc()) {
            $event->getPassport()->getBadge(RememberMeBadge::class)?->disable();
        }
    }
}
