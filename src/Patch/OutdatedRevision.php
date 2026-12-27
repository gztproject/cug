<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

use App\Entity\PatchRevision;

/** Somebody published in the meantime. Nothing was stored: whoever is publishing has to see the newer one first. */
final class OutdatedRevision extends \RuntimeException
{
    public function __construct(public readonly PatchRevision $newest)
    {
        parent::__construct('The patch has a newer revision.');
    }
}
