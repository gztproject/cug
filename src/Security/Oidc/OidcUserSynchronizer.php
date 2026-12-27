<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Entity\CrewMembership;
use App\Entity\User;
use App\Enum\MembershipSource;
use App\Repository\CrewRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/** Finds or makes the account for an identity and gives it what its groups say, at every sign-in. */
final readonly class OidcUserSynchronizer
{
    public function __construct(
        private UserRepository $users,
        private CrewRepository $crews,
        private EntityManagerInterface $entityManager,
        private OidcSettings $settings,
        private LoggerInterface $logger,
    ) {
    }

    /** @return ?User null when none of the user's groups gives access */
    public function synchronize(OidcIdentity $identity): ?User
    {
        $access = $this->settings->roleMap->resolve($identity->groups);
        if (null === $access) {
            return null;
        }

        $user = $this->users->findByOidcIdentity($identity->issuer, $identity->subject);
        if (null === $user) {
            $user = new User();
            $user->linkOidc($identity->issuer, $identity->subject);
            $this->entityManager->persist($user);
        }

        // With a local password the address is also a login name, so leave that to the user.
        if (null === $user->getPassword()) {
            $user->setName(mb_substr($identity->name, 0, 120));
            $user->setEmail(mb_substr($identity->email, 0, 180));
        }

        $user->setAdmin($access->admin);
        $this->synchronizeCrews($user, $access);
        $this->entityManager->flush();

        return $user;
    }

    private function synchronizeCrews(User $user, GrantedAccess $access): void
    {
        foreach ($user->getMemberships()->toArray() as $membership) {
            if (MembershipSource::Oidc === $membership->getSource() && !isset($access->crewRoles[$membership->getCrew()->getSlug()])) {
                $user->getMemberships()->removeElement($membership);
            }
        }

        foreach ($access->crewRoles as $slug => $role) {
            $crew = $this->crews->findOneBy(['slug' => $slug]);
            if (null === $crew) {
                $this->logger->warning('OIDC_ROLE_MAP names a crew that does not exist: {crew}', ['crew' => $slug]);
                continue;
            }

            $membership = $user->getMembershipIn($crew);
            if (null === $membership) {
                CrewMembership::of($user, $crew, $role, MembershipSource::Oidc);
            } else {
                $membership->setRole($role)->setSource(MembershipSource::Oidc);
            }
        }
    }
}
