<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use League\Bundle\OAuth2ServerBundle\Event\AuthorizationRequestResolveEvent;
use League\Bundle\OAuth2ServerBundle\OAuth2Events;
use League\OAuth2\Server\Exception\OAuthServerException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Claude has to say which server it wants the token for (RFC 8707), and only this one will do.
 *
 * Somebody could set up a server of their own that sends people here to sign in. They would see CUG asking
 * about Claude, say yes, and Claude would bring the token to that other server.
 */
// Before App\OAuth\ConsentListener asks the person.
#[AsEventListener(OAuth2Events::AUTHORIZATION_REQUEST_RESOLVE, priority: 10)]
final readonly class RequireResourceListener
{
    public function __construct(
        private Endpoint $endpoint,
        private RequestStack $requests,
    ) {
    }

    public function __invoke(AuthorizationRequestResolveEvent $event): void
    {
        if (!\in_array(Endpoint::SCOPE, array_map(strval(...), $event->getScopes()), true)) {
            return;
        }
        // The library only finds out once the person has said yes.
        if (!$this->endpoint->enabled || !\in_array(Endpoint::SCOPE, array_map(strval(...), $event->getClient()->getScopes()), true)) {
            throw OAuthServerException::invalidScope(Endpoint::SCOPE);
        }
        $resource = $this->requests->getMainRequest()?->query->all()['resource'] ?? null;
        if (!\is_string($resource) || rtrim($resource, '/') !== $this->endpoint->address()) {
            throw new OAuthServerException('The token was asked for another server.', 5, 'invalid_target', 400, 'The address of this one is '.$this->endpoint->address());
        }
    }
}
