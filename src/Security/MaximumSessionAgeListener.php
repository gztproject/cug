<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Security\Oidc\KeptSignIn;
use App\Security\Oidc\KeptSignInAuthenticator;
use App\Security\Oidc\OidcSettings;
use App\Security\Oidc\ProviderUnreachable;
use App\Security\Oidc\Renewal;
use App\Security\Oidc\RenewalRefused;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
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
 * Whoever asked to stay signed in goes on with a new session, and with what they were typing. With an account
 * of the identity provider that takes its word: see isKept().
 */
#[AsEventListener(priority: 7)]
final readonly class MaximumSessionAgeListener
{
    /** How long somebody goes on while the identity provider doesn't answer, and how often it is asked meanwhile. */
    private const int WAITS_FOR_PROVIDER = 86400;
    private const int ASKS_AGAIN_AFTER = 300;
    /** Session key: when the provider was last asked in vain. */
    private const string ASKED_AT = 'oidc_asked_at';
    /** On the request: the provider didn't answer, and they go on for now. */
    private const string WAITING = '_oidc_waiting';

    public function __construct(
        private Security $security,
        private ClockInterface $clock,
        private UrlGeneratorInterface $urls,
        private AdminView $adminView,
        #[Autowire(service: 'security.authenticator.remember_me_handler.main')]
        private RememberMeHandlerInterface $rememberMe,
        private OidcSettings $oidc,
        private KeptSignIn $kept,
        private Renewal $renewal,
        private LoggerInterface $logger,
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
        if ($this->isRemembered($request, $user) || $this->isKept($request, $user, $age)) {
            $this->adminView->switch(false);
            $request->getSession()->migrate(true);

            return;
        }
        if ($request->attributes->getBoolean(self::WAITING)) {
            return;
        }
        $this->security->logout(false);
        $event->setResponse(new RedirectResponse($this->urls->generate('app_login')));
    }

    /**
     * Whoever stays signed in through the identity provider: it is asked again, and their groups are read again.
     *
     * If it doesn't answer, they go on as they are and it is asked again later, for a day at most. A provider that
     * is down shouldn't put a crew out in the middle of a performance, and it couldn't sign them in again either.
     */
    private function isKept(Request $request, UserInterface $user, int $age): bool
    {
        $kept = $user instanceof User && $user->isLinkedToOidc() && $this->oidc->remembers ? $this->kept->read($request) : null;
        if (null === $kept || $kept['user'] !== $user->getUserIdentifier()) {
            return false;
        }
        $session = $request->getSession();
        $now = $this->clock->now()->getTimestamp();
        $waits = $age <= $this->lifetime + self::WAITS_FOR_PROVIDER;
        $asked = $session->get(self::ASKED_AT);
        if ($waits && \is_int($asked) && $now - $asked < self::ASKS_AGAIN_AFTER) {
            $request->attributes->set(self::WAITING, true);

            return false;
        }

        try {
            $renewed = $this->renewal->renew($request, $kept);
        } catch (RenewalRefused) {
            $this->kept->forget($request);

            return false;
        } catch (ProviderUnreachable $exception) {
            $this->logger->warning('Somebody who stays signed in could not be asked about: {reason}', ['reason' => $exception->getMessage()]);
            $session->set(self::ASKED_AT, $now);
            $request->attributes->set(self::WAITING, $waits);

            return false;
        }
        $session->remove(self::ASKED_AT);
        // What they are in the session is what they were. Without this, somebody who is an administrator since
        // then, or no longer, would be taken for another person at their next step and signed out.
        $this->security->login($renewed, KeptSignInAuthenticator::class, 'main');

        return true;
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
