<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Apps carry a token with every request, so theirs have to be encrypted. On the computer itself
 * they needn't be, for development.
 */
#[AsEventListener(priority: 40)]
final readonly class RequireHttpsListener
{
    public const string ADDRESSES = '~^/(?:(?:api|oauth)/|mcp$|\.well-known/(?:cug$|oauth-))~';

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || $request->isSecure() || 1 !== preg_match(self::ADDRESSES, $request->getPathInfo()) || \in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)) {
            return;
        }

        // Read by whoever sets the server up, before anybody has chosen a language.
        $event->setResponse(new JsonResponse([
            'type' => 'urn:cug:problem:https-required',
            'title' => 'HTTPS required',
            'status' => 403,
            'detail' => 'Apps may only connect over HTTPS. If this address does begin with https://, the reverse proxy does not say so: check TRUSTED_PROXIES and the X-Forwarded-Proto header.',
        ], 403, ['Content-Type' => 'application/problem+json']));
    }
}
