<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\GdtfShare;

/** Why the library can't be used now. The reason is a translation key. */
final class GdtfShareProblem extends \RuntimeException
{
    public function __construct(public readonly string $reason, ?\Throwable $previous = null)
    {
        parent::__construct($reason, previous: $previous);
    }
}
