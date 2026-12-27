<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

/** The whole file can't be used. Says why in the words of the person who picked it. */
final class InvalidExchangeFile extends \RuntimeException
{
    /** @param string $reason a translation key */
    public function __construct(public readonly string $reason, /** @var array<string, int|string> */ public readonly array $parameters = [])
    {
        parent::__construct($reason);
    }
}
