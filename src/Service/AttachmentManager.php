<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\AttachmentRevision;
use App\Storage\FileStorage;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Stores uploads together with their database rows: both or neither. */
final readonly class AttachmentManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FileStorage $storage,
    ) {
    }

    public function create(Attachment $attachment, UploadedFile $file, ?string $note = null): AttachmentRevision
    {
        return $this->publish($attachment, $file, $note, function () use ($attachment): int {
            $this->entityManager->persist($attachment);

            return 1;
        });
    }

    public function addRevision(Attachment $attachment, UploadedFile $file, ?string $note = null): AttachmentRevision
    {
        return $this->publish($attachment, $file, $note, function () use ($attachment): int {
            // Two uploads at once must not get the same number.
            $this->entityManager->lock($attachment, LockMode::PESSIMISTIC_WRITE);

            return 1 + (int) $this->entityManager->createQueryBuilder()
                ->select('MAX(r.number)')
                ->from(AttachmentRevision::class, 'r')
                ->where('r.attachment = :attachment')
                ->setParameter('attachment', $attachment)
                ->getQuery()
                ->getSingleScalarResult();
        });
    }

    /** @param \Closure(): int $nextNumber */
    private function publish(Attachment $attachment, UploadedFile $file, ?string $note, \Closure $nextNumber): AttachmentRevision
    {
        $originalFilename = $this->cleanFilename($file->getClientOriginalName());
        $stored = $this->storage->store($file);

        try {
            return $this->entityManager->wrapInTransaction(function () use ($attachment, $stored, $originalFilename, $note, $nextNumber): AttachmentRevision {
                $revision = new AttachmentRevision($attachment, $nextNumber(), $stored, $originalFilename, $note);
                $this->entityManager->persist($revision);

                return $revision;
            });
        } catch (\Throwable $exception) {
            $this->storage->remove($stored->key);

            throw $exception;
        }
    }

    private function cleanFilename(string $name): string
    {
        $name = trim((string) preg_replace('/[\p{C}\/\\\\]+/u', '', $name));

        return '' === $name ? 'file' : mb_substr($name, -255);
    }
}
