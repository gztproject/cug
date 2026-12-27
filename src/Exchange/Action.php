<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

enum Action: string
{
    case Create = 'create';
    case Update = 'update';
    /** Only remember that they are the same. */
    case Link = 'link';
    case Skip = 'skip';
}
