<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Drenso\OidcBundle\Enum\OidcTokenType;
use Drenso\OidcBundle\OidcTokenConstraintProviderInterface;

/** Adds to the bundle's checks (signature, issuer, audience, times, nonce). */
final readonly class IdTokenConstraints implements OidcTokenConstraintProviderInterface
{
    public function __construct(private OidcSettings $settings)
    {
    }

    public function getAdditionalConstraints(OidcTokenType $tokenType): array
    {
        return OidcTokenType::ID === $tokenType ? [new CompleteIdToken($this->settings->clientId)] : [];
    }
}
