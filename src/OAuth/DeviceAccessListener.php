<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\OAuth;

use League\Bundle\OAuth2ServerBundle\Security\Authentication\Token\OAuth2Token;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;

/** An access token only counts while its phone is connected. */
#[AsEventListener]
final readonly class DeviceAccessListener
{
    public function __construct(private DeviceRegistry $devices)
    {
    }

    public function __invoke(AuthenticationTokenCreatedEvent $event): void
    {
        $token = $event->getAuthenticatedToken();
        if ($token instanceof OAuth2Token && !$this->devices->seen($token->getCredentials())) {
            throw new CustomUserMessageAuthenticationException('This device is no longer connected.');
        }
    }
}
