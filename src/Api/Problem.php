<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A refusal that an app can tell from others by its type (RFC 9457). The detail is for the person. */
final class Problem extends HttpException
{
    public const string TYPE = 'urn:cug:problem:';

    /**
     * @param string                         $type       the last part of the address that names the problem
     * @param string                         $detail     a translation key
     * @param array<string, int|string|null> $parameters of the translation
     * @param array<string, mixed>           $members    more for the app to work with
     */
    public function __construct(
        int $status,
        public readonly string $type,
        public readonly string $detail,
        public readonly array $parameters = [],
        public readonly array $members = [],
    ) {
        parent::__construct($status, $type);
    }

    /** @param non-empty-list<array{field: string, detail: string}> $errors already translated */
    public static function invalid(array $errors): self
    {
        return new self(422, 'invalid', 'api.invalid', members: ['errors' => $errors]);
    }
}
