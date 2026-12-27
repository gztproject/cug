<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Seating;

/** Something in the typed rows can't be understood. The reason is a text for the person, in the domain "validators". */
final class InvalidRows extends \InvalidArgumentException
{
    /** @param array<string, string> $parameters */
    public function __construct(public readonly string $reason, public readonly array $parameters = [], public readonly string $field = 'rows')
    {
        parent::__construct($reason);
    }

    public function in(string $field): self
    {
        return new self($this->reason, $this->parameters, $field);
    }
}
