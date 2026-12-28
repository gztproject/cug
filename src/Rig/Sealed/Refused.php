<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig\Sealed;

/** The file can't be shown. The message says why: "not_a_rig" or "too_large". */
final class Refused extends \RuntimeException
{
    public static function notARig(): self
    {
        return new self('not_a_rig');
    }

    public static function tooLarge(): self
    {
        return new self('too_large');
    }
}
