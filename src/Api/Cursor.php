<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\Uid\Uuid;

/** Where a list goes on: after the record with this name and id. Apps pass it back without looking inside. */
final readonly class Cursor implements \Stringable
{
    public function __construct(
        public string $name,
        public string $id,
    ) {
    }

    public static function read(string $cursor): self
    {
        $parts = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);
        if (!\is_array($parts) || !\is_string($parts[0] ?? null) || !\is_string($parts[1] ?? null) || !Uuid::isValid($parts[1]) || str_contains($parts[0], "\0")) {
            throw new Problem(400, 'bad-request', 'api.bad_cursor');
        }

        return new self($parts[0], $parts[1]);
    }

    public function __toString(): string
    {
        return rtrim(strtr(base64_encode(json_encode([$this->name, $this->id], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    }
}
