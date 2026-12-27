<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Storage;

use App\Enum\PreviewType;

/** What the server found out about a file while storing it. */
final readonly class StoredFile
{
    public function __construct(
        public string $key,
        public string $mimeType,
        public int $size,
        public string $sha256,
        public PreviewType $previewType,
    ) {
    }
}
