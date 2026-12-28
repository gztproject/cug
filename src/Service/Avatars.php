<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Avatar;
use App\Entity\User;
use App\Storage\Thumbnailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\File;

/** Pictures of the people who use the site. Only a small square is kept, never what they uploaded. */
final readonly class Avatars
{
    /** Shown at up to 80 pixels, and phones have three of theirs for one. */
    private const int SIDE = 256;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private Thumbnailer $thumbnailer,
    ) {
    }

    /** @return bool false when it isn't a picture that this server can read */
    public function set(User $user, File $file): bool
    {
        $image = $this->thumbnailer->square($file->getPathname(), self::SIDE);
        if (null === $image) {
            return false;
        }
        $avatar = $this->of($user);
        null === $avatar ? $this->entityManager->persist(new Avatar($user, $image)) : $avatar->setImage($image);
        // A new address for each picture, so that browsers may keep the old one.
        $user->setAvatarKey(bin2hex(random_bytes(8)));
        $this->entityManager->flush();

        return true;
    }

    public function remove(User $user): void
    {
        $avatar = $this->of($user);
        if (null !== $avatar) {
            $this->entityManager->remove($avatar);
        }
        $user->setAvatarKey(null);
        $this->entityManager->flush();
    }

    public function find(string $userId, string $key): ?string
    {
        $user = $this->entityManager->find(User::class, $userId);

        return null !== $user && $user->getAvatarKey() === $key ? $this->of($user)?->getImage() : null;
    }

    private function of(User $user): ?Avatar
    {
        return $this->entityManager->getRepository(Avatar::class)->findOneBy(['user' => $user]);
    }
}
