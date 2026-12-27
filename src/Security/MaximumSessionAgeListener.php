<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Ends a session SESSION_LIFETIME seconds after sign-in, however busy it is. Groups at
 * the identity provider are read at sign-in only, so this is also how long somebody
 * removed from a group can stay.
 */
#[AsEventListener(priority: 7)]
final readonly class MaximumSessionAgeListener
{
    public function __construct(
        private Security $security,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urls,
        #[Autowire(env: 'int:SESSION_LIFETIME')]
        private int $lifetime,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        // An app signs in with a token, even if a browser sends its cookie along.
        if (!$event->isMainRequest() || true === $this->security->getFirewallConfig($request)?->isStateless() || !$request->hasPreviousSession() || null === $this->security->getUser()) {
            return;
        }

        // Signing in starts the session anew, so its age is the time since then.
        $age = $this->clock->now()->getTimestamp() - $request->getSession()->getMetadataBag()->getCreated();
        if ($age > $this->lifetime) {
            $this->security->logout(false);
            $event->setResponse(new RedirectResponse($this->urls->generate('app_login')));
        }
    }
}
