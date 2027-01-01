<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Mcp;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Tells a client without the right token where to get one. Without this, Claude wouldn't know that it can sign in. */
// After App\Api\ProblemListener has written the answer.
#[AsEventListener(priority: 5)]
final readonly class ChallengeListener
{
    public function __construct(private Endpoint $endpoint)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (!$this->endpoint->enabled || !$event->isMainRequest() || !Endpoint::isAsked($event->getRequest())) {
            return;
        }
        $error = match ($response->getStatusCode()) {
            401 => $event->getRequest()->headers->has('Authorization') ? 'error="invalid_token", ' : '',
            // The token of something else, such as the phone app. Every other refusal has another reason.
            403 => str_contains((string) $response->getContent(), 'insufficient-scope') ? 'error="insufficient_scope", ' : null,
            default => null,
        };
        if (null !== $error) {
            $response->headers->set('WWW-Authenticate', \sprintf('Bearer %sscope="%s", resource_metadata="%s"', $error, Endpoint::SCOPE, $this->endpoint->metadataAddress()));
        }
    }
}
