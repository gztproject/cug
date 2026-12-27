<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/** Refuses passwords, not just the form, when local login is switched off. */
#[AsEventListener(priority: 512)]
final readonly class LocalLoginGuard
{
    public function __construct(
        #[Autowire(env: 'bool:LOCAL_LOGIN_ENABLED')]
        private bool $enabled,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        if (!$this->enabled && $event->getPassport()->hasBadge(PasswordCredentials::class)) {
            throw new CustomUserMessageAuthenticationException('login.local_disabled');
        }
    }
}
