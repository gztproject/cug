<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Entity\User;
use Drenso\OidcBundle\Exception\OidcException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Signs in whoever comes back from the identity provider.
 *
 * Coming back to link an account is handled by App\Controller\OidcController instead.
 */
final class OidcAuthenticator extends AbstractAuthenticator
{
    use TargetPathTrait;

    /** Session key: the id of the signed-in user who asked to link their account. */
    public const LINK_INTENT = 'oidc_link_user';
    /** Session key: they ticked that they want to stay signed in on this device. */
    public const STAY_INTENT = 'oidc_stay';
    /** On the request: the refresh token that the provider gave with the sign-in. */
    private const string REFRESH_TOKEN = '_oidc_refresh_token';

    public function __construct(
        private readonly OidcSettings $settings,
        private readonly OidcIdentityReader $identities,
        private readonly OidcUserSynchronizer $synchronizer,
        private readonly KeptSignIn $kept,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $this->settings->enabled
            && 'app_oidc_callback' === $request->attributes->get('_route')
            && !($request->hasPreviousSession() && $request->getSession()->has(self::LINK_INTENT));
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $identity = $this->identities->readCallback($request);
        } catch (AuthenticationException|OidcException|\UnexpectedValueException $exception) {
            $this->logger->warning('OIDC sign-in failed: {reason}', ['reason' => $exception->getMessage()]);

            throw new CustomUserMessageAuthenticationException('login.oidc_failed', previous: $exception);
        }

        $user = $this->synchronizer->synchronize($identity)
            ?? throw new CustomUserMessageAuthenticationException('login.oidc_no_access');
        $request->attributes->set(self::REFRESH_TOKEN, $identity->refreshToken);

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        $target = $this->getTargetPath($request->getSession(), $firewallName);
        $response = new RedirectResponse($target ?? $this->urls->generate('app_home'));

        // A sign-in without the tick ends what an earlier one on this device asked for.
        $refreshToken = $request->attributes->get(self::REFRESH_TOKEN);
        $user = $token->getUser();
        $stays = true === $request->getSession()->remove(self::STAY_INTENT) && $this->settings->remembers && \is_string($refreshToken) && $user instanceof User;
        $cookie = $stays ? $this->kept->seal($request, $user, $refreshToken) : null;
        if ($stays && null === $cookie) {
            $this->logger->warning('The identity provider\'s refresh token is too long for a cookie, so nobody can stay signed in.');
        }
        if (null !== $cookie || $request->cookies->has(KeptSignIn::COOKIE)) {
            $this->kept->keep($request, $cookie ?? $this->kept->cookie($request, ''));
        }

        return $response;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);

        return new RedirectResponse($this->urls->generate('app_login'));
    }
}
