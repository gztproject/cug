<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Enum;

enum MembershipSource: string
{
    /** Set by an administrator; sign-in leaves it alone. */
    case Manual = 'manual';
    /** Follows the identity provider's groups and is brought up to date at each sign-in. */
    case Oidc = 'oidc';
}
