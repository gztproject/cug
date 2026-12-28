<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Cues;

final class InvalidShowFile extends \RuntimeException
{
    /** @param string $reason a translation key */
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
