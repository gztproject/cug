<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Visibility;

/** Who keeps a record (a crew, or its owner alone when null) and whether everybody may see it. */
final readonly class Scope
{
    public function __construct(
        public ?Crew $crew = null,
        public bool $everyone = false,
    ) {
    }

    public function visibility(): Visibility
    {
        return match (true) {
            $this->everyone => Visibility::Everyone,
            null !== $this->crew => Visibility::Crew,
            default => Visibility::Owner,
        };
    }
}
