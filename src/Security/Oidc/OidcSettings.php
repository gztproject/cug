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
    /** The scope that asks the provider for a refresh token. */
    public const string STAYS = 'offline_access';
    /** Whether people may stay signed in: OIDC_SCOPES names the scope for it. It is asked for only when somebody ticks that. */
    public bool $remembers;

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
        $words = preg_split('/\s+/', trim($scopes), flags: \PREG_SPLIT_NO_EMPTY) ?: [];
        $this->remembers = $enabled && \in_array(self::STAYS, $words, true);
        $this->scopes = array_values(array_unique(['openid', ...array_filter($words, static fn (string $word): bool => self::STAYS !== $word)]));
        $this->roleMap = $enabled ? RoleMap::parse($roleMap) : RoleMap::parse('');
    }
}
