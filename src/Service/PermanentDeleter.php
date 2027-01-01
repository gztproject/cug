<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\EquipmentItem;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\SeatingPlan;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Repository\AttachmentRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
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
        private PatchRepository $patches,
        private PerformanceRepository $performances,
        private FileStorage $storage,
    ) {
    }

    public function delete(Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance $record): void
    {
        $withFiles = match (true) {
            $record instanceof Attachment, $record instanceof Patch => [$record],
            $record instanceof Contact, $record instanceof EquipmentItem, $record instanceof SeatingPlan => [],
            $record instanceof Venue, $record instanceof Space => [...$this->attachments->findAllUnder($record), ...$this->patches->findAllUnder($record)],
            default => $this->attachments->findAllUnder($record),
        };

        $keys = [];
        foreach ($withFiles as $item) {
            foreach ($item->getRevisions() as $revision) {
                $keys[] = $revision->getStorageKey();
            }
        }

        foreach ($this->onlyThere($record) as $show) {
            $this->entityManager->remove($show);
        }
        $this->entityManager->remove($record);
        $this->entityManager->flush();

        foreach ($keys as $key) {
            $this->storage->remove($key);
        }
    }

    /** @return iterable<Show> what happens only once, and would be left without its date */
    private function onlyThere(Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance $record): iterable
    {
        $performances = match (true) {
            $record instanceof Performance => [$record],
            $record instanceof Venue, $record instanceof Space => $this->performances->findAllAt($record),
            default => [],
        };
        foreach ($performances as $performance) {
            if ($performance->getShow()->isOneOff()) {
                yield $performance->getShow();
            }
        }
    }
}
