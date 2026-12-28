<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\AppRelease;

use App\Entity\AppRelease;
use App\Storage\FileStorage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\File;

/** Adds and removes versions of the app, each with its file: both or neither. */
final readonly class AppReleases
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FileStorage $storage,
    ) {
    }

    public function add(string $version, File $file, ?string $note = null): AppRelease
    {
        $stored = $this->storage->store($file);
        try {
            $release = new AppRelease($version, $stored, $note);
            $this->entityManager->persist($release);
            $this->entityManager->flush();

            return $release;
        } catch (\Throwable $exception) {
            $this->storage->remove($stored->key);

            throw $exception;
        }
    }

    /** The row goes first, as in PermanentDeleter. */
    public function remove(AppRelease $release): void
    {
        $this->entityManager->remove($release);
        $this->entityManager->flush();
        $this->storage->remove($release->getStorageKey());
    }
}
