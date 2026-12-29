<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Puts the cookie on the answer, whoever decided about it while the request was read. */
#[AsEventListener]
final readonly class KeptSignInListener
{
    public function __invoke(ResponseEvent $event): void
    {
        $cookie = $event->getRequest()->attributes->get(KeptSignIn::ATTRIBUTE);
        if ($event->isMainRequest() && $cookie instanceof Cookie) {
            $event->getResponse()->headers->setCookie($cookie);
        }
    }
}
