<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

use App\Enum\LinkKind;

final readonly class LinkRecord
{
    public function __construct(
        public string $title,
        public string $url,
        public LinkKind $kind,
        public ?string $format,
    ) {
    }
}
