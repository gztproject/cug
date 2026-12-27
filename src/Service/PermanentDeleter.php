<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\EquipmentItem;
use App\Entity\Space;
use App\Entity\Venue;
use App\Repository\AttachmentRepository;
use App\Storage\FileStorage;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deletes for good. The rows go first, with everything that hangs on them, and the
 * files only after that has been committed: a failure can leave a stray file
 * ("app:files:verify" finds those), never a row without its file.
 */
final readonly class PermanentDeleter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AttachmentRepository $attachments,
        private FileStorage $storage,
    ) {
    }

    public function delete(Venue|Space|EquipmentItem|Contact|Attachment $record): void
    {
        $attachments = match (true) {
            $record instanceof Venue => $this->attachments->findAllAtVenue($record),
            $record instanceof Space => $this->attachments->findBy(['space' => $record]),
            $record instanceof Attachment => [$record],
            default => [],
        };

        $keys = [];
        foreach ($attachments as $attachment) {
            foreach ($attachment->getRevisions() as $revision) {
                $keys[] = $revision->getStorageKey();
            }
        }

        $this->entityManager->remove($record);
        $this->entityManager->flush();

        foreach ($keys as $key) {
            $this->storage->remove($key);
        }
    }
}
