<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

/** What is wrong with one venue in the file. The others can still be imported. */
final readonly class Problem
{
    /**
     * @param string                    $field      the label of the field, a translation key
     * @param string                    $message    a translation key, or a sentence from the validator
     * @param array<string, int|string> $parameters
     * @param ?int                      $position   which space, item or link it is, from 1
     */
    public function __construct(
        public string $field,
        public string $message,
        public array $parameters = [],
        public ?int $position = null,
    ) {
    }
}
