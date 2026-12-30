<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

use App\Entity\Patch;
use App\Entity\PatchRevision;
use App\Storage\FileStorage;
use App\Storage\StoredFile;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\File;

/** Publishes venue files: the only way a patch gets a revision, from the site and from the app. */
final readonly class PatchManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private FileStorage $storage,
        private VenueFileReader $reader,
        private VenueFileEditor $editor,
        private ClockInterface $clock,
        /**
         * Whether the site may put places, bars and heads without an address into a file. That makes it
         * version 2 of the format, which an app from before it refuses to open.
         */
        #[Autowire('%env(bool:PLOT_EDIT_ENABLED)%')]
        public bool $canEditPlot = false,
    ) {
    }

    /**
     * What the file holds, checked. The caller needs it before publishing, for the name.
     *
     * @throws InvalidVenueFile
     */
    public function inspect(File $file): VenueFile
    {
        // One byte more than allowed is enough to see that it is too large.
        return $this->reader->read((string) file_get_contents($file->getPathname(), length: VenueFileReader::MAX_BYTES + 1));
    }

    /** What a stored revision holds, for the heads table. */
    public function read(PatchRevision $revision): VenueFile
    {
        return $this->reader->read((string) file_get_contents($this->storage->path($revision->getStorageKey())));
    }

    /**
     * Publishes what somebody changed on the site, as a new revision or as a patch of its own.
     *
     * @param PatchRevision $base     what they changed
     * @param ?Patch        $separate a new one, not saved yet
     *
     * @throws InvalidVenueFile
     * @throws OutdatedRevision
     */
    public function edit(PatchRevision $base, HeadChanges $changes, ?string $note = null, ?Patch $separate = null): PatchRevision
    {
        if ($changes->isEmpty()) {
            throw new InvalidVenueFile('patch.editor.nothing');
        }
        if (!$this->canEditPlot && $changes->makesAPlot()) {
            throw new InvalidVenueFile('patch.editor.plot_off');
        }
        $space = ($separate ?? $base->getPatch())->getSpace();
        $width = (int) round(1000 * (float) $space->getStageWidth());
        $depth = (int) round(1000 * (float) $space->getStageDepth());
        $stage = min($width, $depth) >= 1 && max($width, $depth) <= VenueFileReader::MAX_REACH ? ['width' => $width, 'depth' => $depth] : null;
        $bytes = $this->editor->edit((string) file_get_contents($this->storage->path($base->getStorageKey())), $changes, $this->clock->now(), $separate?->getName(), $stage);
        $path = (string) tempnam(sys_get_temp_dir(), 'patch');
        try {
            file_put_contents($path, $bytes);
            $file = new File($path);

            return null === $separate
                ? $this->publish($base->getPatch(), $file, $this->reader->read($bytes), $base->getNumber(), $note)
                : $this->create($separate, $file, $this->reader->read($bytes), $note);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function create(Patch $patch, File $file, VenueFile $content, ?string $note = null): PatchRevision
    {
        $patch->setExternalId($content->externalId);
        $stored = $this->storage->store($file);
        try {
            return $this->entityManager->wrapInTransaction(function () use ($patch, $stored, $content, $note): PatchRevision {
                $this->entityManager->persist($patch);
                $revision = new PatchRevision($patch, 1, $stored, $content, $note);
                $this->entityManager->persist($revision);

                return $revision;
            });
        } catch (\Throwable $exception) {
            $this->storage->remove($stored->key);

            throw $exception;
        }
    }

    /**
     * Returns the newest revision instead of a new one when it holds the same bytes.
     *
     * @param int $base the revision that the change was made from
     *
     * @throws InvalidVenueFile when the file is a different patch
     * @throws OutdatedRevision when $base isn't the newest any more
     */
    public function publish(Patch $patch, File $file, VenueFile $content, int $base, ?string $note = null): PatchRevision
    {
        $sha256 = hash_file('sha256', $file->getPathname());
        $stored = null;
        try {
            // Not thrown inside: that would close the entity manager, and the page still needs it.
            $result = $this->entityManager->wrapInTransaction(function () use ($patch, $file, $content, $base, $note, $sha256, &$stored): PatchRevision|\Exception {
                // Two at once: the second waits here, and then sees what the first has published.
                $this->entityManager->lock($patch, LockMode::PESSIMISTIC_WRITE);
                $newest = $this->entityManager->getRepository(PatchRevision::class)->findOneBy(['patch' => $patch], ['number' => 'DESC'])
                    ?? throw new \LogicException('A patch always has a revision.');
                if ($newest->getSha256() === $sha256) {
                    return $newest;
                }
                if (null !== $patch->getExternalId() && null !== $content->externalId && $patch->getExternalId() !== $content->externalId) {
                    return new InvalidVenueFile('patch.refused.different_patch', ['name' => $content->name ?? '']);
                }
                if ($newest->getNumber() !== $base) {
                    return new OutdatedRevision($newest);
                }
                $stored = $this->storage->store($file);
                $patch->setExternalId($content->externalId ?? $patch->getExternalId());
                $revision = new PatchRevision($patch, $newest->getNumber() + 1, $stored, $content, $note);
                $this->entityManager->persist($revision);

                return $revision;
            });
        } catch (\Throwable $exception) {
            if ($stored instanceof StoredFile) {
                $this->storage->remove($stored->key);
            }

            throw $exception;
        }

        return $result instanceof \Exception ? throw $result : $result;
    }
}
