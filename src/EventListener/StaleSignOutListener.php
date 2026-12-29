<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\LogoutException;

/**
 * Signing out takes a token, so that no other page can do it for somebody. A button on a page that was open
 * since before they last signed in has an old one. Then the profile comes again, with a button that works, or
 * the sign-in page for whoever is out already. An error page would leave them guessing whether they still are in.
 *
 * After the firewall, which makes "forbidden" out of the refused sign-out.
 */
#[AsEventListener(priority: -8)]
final readonly class StaleSignOutListener
{
    public function __construct(private UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if ($event->getThrowable()->getPrevious() instanceof LogoutException) {
            $event->setResponse(new RedirectResponse($this->urls->generate('app_account'), Response::HTTP_SEE_OTHER));
        }
    }
}
