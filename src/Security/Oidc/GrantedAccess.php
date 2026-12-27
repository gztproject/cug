<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use App\Enum\CrewRole;

final readonly class GrantedAccess
{
    /** @param array<string, CrewRole> $crewRoles by the crew's short name */
    public function __construct(
        public bool $admin,
        public array $crewRoles,
    ) {
    }
}
