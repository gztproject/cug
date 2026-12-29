<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The user's own choice, then the one made in this browser, then DEFAULT_LOCALE.
 *
 * The browser's language doesn't count: many people here have theirs in English, and the site is Slovenian first.
 * An app's does, because it asks for the language that the app itself is shown in.
 */
#[AsEventListener(event: RequestEvent::class, priority: 6)]
// An address that doesn't exist fails before that, and its error page needs a language too.
#[AsEventListener(event: ExceptionEvent::class, priority: 16)]
final readonly class UserLocaleListener
{
    public const COOKIE = 'language';

    /** @param list<string> $locales */
    public function __construct(
        private Security $security,
        private LocaleSwitcher $localeSwitcher,
        #[Autowire('%kernel.enabled_locales%')]
        private array $locales,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale,
    ) {
    }

    public function __invoke(RequestEvent|ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || str_starts_with($event->getRequest()->getPathInfo(), '/healthz')) {
            return;
        }

        $request = $event->getRequest();
        $user = $this->security->getUser();
        $asked = $request->headers->has('Accept-Language') && str_starts_with($request->getPathInfo(), '/api/') ? $request->getPreferredLanguage($this->locales) : null;
        $chosen = $asked ?? ($user instanceof User ? $user->getLocale() : null) ?? $request->cookies->getString(self::COOKIE);
        $locale = \in_array($chosen, $this->locales, true) ? $chosen : $this->defaultLocale;
        $request->setLocale($locale);
        $this->localeSwitcher->setLocale($locale);
    }
}
