<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Signs in whoever comes back without a session and asked to stay signed in through the identity provider: after
 * the browser was closed, or the phone put the app away.
 *
 * The provider is asked every time, so somebody who was taken out of their group there doesn't come in.
 */
final class KeptSignInAuthenticator extends AbstractAuthenticator
{
    public function __construct(
        private readonly OidcSettings $settings,
        private readonly KeptSignIn $kept,
        private readonly Renewal $renewal,
        private readonly TokenStorageInterface $tokens,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        // Whoever has a session is signed in already. Coming back from the provider is the other authenticator's.
        if (!$this->settings->remembers || null !== $this->tokens->getToken() || !$request->cookies->has(KeptSignIn::COOKIE) || 'app_oidc_callback' === $request->attributes->get('_route')) {
            return false;
        }

        // Only once something asks who is there, as the framework's own "remember me" does it.
        return null;
    }

    public function authenticate(Request $request): Passport
    {
        $kept = $this->kept->read($request) ?? throw new CustomUserMessageAuthenticationException('login.kept_ended');
        try {
            $user = $this->renewal->renew($request, $kept);
        } catch (RenewalRefused $exception) {
            throw new CustomUserMessageAuthenticationException('login.kept_ended', previous: $exception);
        } catch (ProviderUnreachable $exception) {
            $this->logger->warning('Somebody who stays signed in could not be asked about: {reason}', ['reason' => $exception->getMessage()]);

            // Not forgotten: once the provider answers again, they come in.
            throw new ProviderDoesNotAnswer('login.oidc_unreachable', previous: $exception);
        }

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $session = $request->getSession();
        if ($exception instanceof ProviderDoesNotAnswer) {
            // Once, however many things the page asked for.
            if ($session instanceof FlashBagAwareSessionInterface && !\in_array('login.oidc_unreachable', $session->getFlashBag()->peek('error'), true)) {
                $session->getFlashBag()->add('error', 'login.oidc_unreachable');
            }
        } else {
            // Also for a disabled account, which the user checker refuses.
            $this->kept->forget($request);
        }

        // They go on as nobody, and a page that needs somebody sends them to the sign-in.
        return null;
    }
}
