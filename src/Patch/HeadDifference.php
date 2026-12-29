<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Patch;

/** What happened to one head from one version of a patch to another. */
final readonly class HeadDifference
{
    public const string ADDED = 'new';
    public const string GONE = 'gone';
    public const string CHANGED = 'changed';

    public function __construct(
        /** As it is in the newer version, or as it last was. */
        public PatchHead $head,
        public string $what,
        /** @var array<string, array{before: string, after: string}> by a translation key */
        public array $facts = [],
    ) {
    }
}
