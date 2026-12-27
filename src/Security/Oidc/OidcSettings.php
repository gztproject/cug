<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class OidcSettings
{
    public RoleMap $roleMap;

    /** @var list<string> */
    public array $scopes;

    public function __construct(
        #[Autowire(env: 'bool:OIDC_ENABLED')]
        public bool $enabled,
        #[Autowire(env: 'OIDC_LABEL')]
        public string $label,
        #[Autowire(env: 'OIDC_ISSUER')]
        public string $issuer,
        #[Autowire(env: 'OIDC_CLIENT_ID')]
        public string $clientId,
        #[Autowire(env: 'OIDC_GROUP_CLAIM')]
        public string $groupClaim,
        #[Autowire(env: 'OIDC_SCOPES')]
        string $scopes,
        #[Autowire(env: 'OIDC_ROLE_MAP')]
        string $roleMap,
    ) {
        $words = preg_split('/\s+/', trim($scopes), flags: \PREG_SPLIT_NO_EMPTY);
        $this->scopes = array_values(array_unique(['openid', ...(false === $words ? [] : $words)]));
        $this->roleMap = $enabled ? RoleMap::parse($roleMap) : RoleMap::parse('');
    }
}
