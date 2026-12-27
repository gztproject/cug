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

/** The user's own choice, then the one made in this browser, then the browser's language, then DEFAULT_LOCALE. */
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
        if (!$event->isMainRequest() || '/healthz' === $event->getRequest()->getPathInfo()) {
            return;
        }

        $request = $event->getRequest();
        $user = $this->security->getUser();
        $chosen = ($user instanceof User ? $user->getLocale() : null) ?? $request->cookies->getString(self::COOKIE);
        if (!\in_array($chosen, $this->locales, true)) {
            // The first one is what getPreferredLanguage() falls back to.
            $chosen = $request->getPreferredLanguage(array_values(array_unique([$this->defaultLocale, ...$this->locales])));
        }

        $locale = $chosen ?? $this->defaultLocale;
        $request->setLocale($locale);
        $this->localeSwitcher->setLocale($locale);
    }
}
