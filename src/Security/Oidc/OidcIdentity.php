<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

/** Somebody the identity provider vouches for. Issuer and subject together identify them. */
final readonly class OidcIdentity
{
    /**
     * @param list<string> $groups
     * @param ?string      $refreshToken with which the provider can be asked again, if it gave one
     */
    public function __construct(
        public string $issuer,
        public string $subject,
        public string $name,
        public string $email,
        public array $groups,
        #[\SensitiveParameter]
        public ?string $refreshToken = null,
    ) {
    }
}
