<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\RememberMe\RememberMeDetails;
use Symfony\Component\Security\Http\RememberMe\RememberMeHandlerInterface;

/**
 * Ends a session SESSION_LIFETIME seconds after sign-in, however busy it is. Groups at
 * the identity provider are read at sign-in only, so this is also how long somebody
 * removed from a group can stay.
 *
 * Whoever asked to stay signed in goes on with a new session, and with what they were typing.
 */
#[AsEventListener(priority: 7)]
final readonly class MaximumSessionAgeListener
{
    public function __construct(
        private Security $security,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urls,
        private AdminView $adminView,
        #[Autowire(service: 'security.authenticator.remember_me_handler.main')]
        private RememberMeHandlerInterface $rememberMe,
        #[Autowire(env: 'int:SESSION_LIFETIME')]
        private int $lifetime,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $user = $this->security->getUser();
        // An app signs in with a token, even if a browser sends its cookie along.
        if (!$event->isMainRequest() || true === $this->security->getFirewallConfig($request)?->isStateless() || !$request->hasPreviousSession() || null === $user) {
            return;
        }

        // Signing in starts the session anew, so its age is the time since then.
        $age = $this->clock->now()->getTimestamp() - $request->getSession()->getMetadataBag()->getCreated();
        if ($age <= $this->lifetime) {
            return;
        }
        if ($this->isRemembered($request, $user)) {
            $this->adminView->switch(false);
            $request->getSession()->migrate(true);

            return;
        }
        $this->security->logout(false);
        $event->setResponse(new RedirectResponse($this->urls->generate('app_login')));
    }

    /** Also renews the cookie. */
    private function isRemembered(Request $request, UserInterface $user): bool
    {
        $cookie = $request->cookies->all()['cug_remember'] ?? null;
        if (!\is_string($cookie) || '' === $cookie) {
            return false;
        }
        try {
            return $this->rememberMe->consumeRememberMeCookie(RememberMeDetails::fromRawCookie($cookie))->getUserIdentifier() === $user->getUserIdentifier();
        } catch (AuthenticationException) {
            return false;
        }
    }
}
