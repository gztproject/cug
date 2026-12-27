<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\OAuth;

use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

/**
 * Asks before an app gets in, every time. The address the app is called back at belongs to whichever
 * app on the phone claims it, so an earlier yes says nothing about the one that asks now (RFC 8252, 8.6).
 */
final readonly class ConsentListener
{
    private const string TOKEN = 'oauth_consent';
    private const string TARGET = '_oauth_redirect';

    public function __construct(
        private RequestStack $requests,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
    ) {
    }

    #[AsEventListener(OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE)]
    public function ask(AuthorizationRequestResolveEvent $event): void
    {
        $request = $this->requests->getMainRequest();
        \assert(null !== $request);
        $answer = $request->request->getString('decision');
        if ($request->isMethod('POST') && \in_array($answer, ['allow', 'deny'], true)
            && $this->tokens->isTokenValid(new CsrfToken(self::TOKEN, $request->request->getString('_token')))) {
            $event->resolveAuthorization('allow' === $answer);

            return;
        }

        $request->attributes->set(self::TARGET, $event->getRedirectUri() ?? (string) ($event->getClient()->getRedirectUris()[0] ?? ''));
        $event->setResponse(new Response($this->twig->render('oauth/consent.html.twig', [
            'app_name' => $event->getClient()->getName(),
            'scopes' => array_map(strval(...), $event->getScopes()),
            'token_id' => self::TOKEN,
        ])));
    }

    /**
     * A form may only lead back to this site, and browsers check where the answer to it leads as well.
     * So this one page names the app's address, or the app would never be called back.
     */
    #[AsEventListener(priority: -10)]
    public function letTheFormLeadToTheApp(ResponseEvent $event): void
    {
        $target = $event->getRequest()->attributes->get(self::TARGET);
        $policy = $event->getResponse()->headers->get('Content-Security-Policy');
        if (!\is_string($target) || null === $policy || 1 !== preg_match('~^(?:(?<origin>https?://[a-z0-9.-]+(?::\d+)?)(?:/|$)|(?<scheme>[a-z][a-z0-9+.-]*:))~i', $target, $parts)) {
            return;
        }
        $source = '' === $parts['origin'] ? $parts['scheme'] : $parts['origin'];
        $event->getResponse()->headers->set('Content-Security-Policy', str_replace("form-action 'self'", "form-action 'self' ".$source, $policy));
    }

    /** A person looks at this address, so a request that an app got wrong ends on a page. */
    #[AsEventListener]
    public function explainARefusal(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if ('oauth2_authorize' !== $event->getRequest()->attributes->get('_route') || !$response->isClientError() || 'application/json' !== $response->headers->get('Content-Type')) {
            return;
        }
        $error = json_decode((string) $response->getContent(), true);
        $error = \is_array($error) ? $error : [];
        $event->setResponse(new Response($this->twig->render('oauth/refused.html.twig', [
            'reason' => implode(' ', array_filter([$error['error_description'] ?? null, $error['hint'] ?? null], \is_string(...))),
        ]), $response->getStatusCode()));
    }
}
