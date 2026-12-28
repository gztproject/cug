<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

use App\Entity\AttachmentRevision;
use App\Storage\FileStorage;

/** Knows which uploads are rigs. */
final readonly class RigFiles
{
    public function __construct(private RigReader $reader, private FileStorage $storage)
    {
    }

    /** @return Rig|string|null why it can't be shown, as a translation key, or null for any other file */
    public function open(AttachmentRevision $revision): Rig|string|null
    {
        if (RigReader::EXTENSION !== strtolower($revision->getExtension() ?? '')) {
            return null;
        }
        try {
            return $this->reader->read($this->storage->path($revision->getStorageKey()), $revision->getSha256());
        } catch (InvalidRig $refused) {
            return $refused->reason;
        }
    }
}
