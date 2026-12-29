<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

/** One notification, already in the language of whoever gets it. */
final readonly class News
{
    /**
     * @param string $path the page it opens
     * @param string $tag  a later one with the same tag takes the place of this one
     */
    public function __construct(
        public string $title,
        public string $text,
        public string $path,
        public string $tag,
    ) {
    }

    public function toJson(): string
    {
        // What is encrypted has to fit into 4 kB.
        return json_encode([
            'title' => mb_strimwidth($this->title, 0, 100, '…'),
            'text' => mb_strimwidth($this->text, 0, 400, '…'),
            'path' => $this->path,
            'tag' => $this->tag,
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
