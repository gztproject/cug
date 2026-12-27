<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

#[AsEventListener]
final readonly class RecordLoginListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        // An app signs in with every request.
        if ('main' !== $event->getFirewallName()) {
            return;
        }
        $user = $event->getUser();
        if ($user instanceof User) {
            $user->setLastLoginAt($this->clock->now());
            $this->entityManager->flush();
        }
    }
}
