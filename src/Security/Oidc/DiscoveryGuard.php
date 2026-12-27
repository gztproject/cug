<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Drenso\OidcBundle\Exception\OidcConfigurationException;
use Drenso\OidcBundle\OidcWellKnownParserInterface;

/** The discovery document must be the one of the configured issuer (OpenID Connect Discovery 4.3). */
final readonly class DiscoveryGuard implements OidcWellKnownParserInterface
{
    public function __construct(private OidcSettings $settings)
    {
    }

    public function parseWellKnown(array $config): array
    {
        $issuer = $config['issuer'] ?? null;
        if (!\is_string($issuer) || rtrim($issuer, '/') !== rtrim($this->settings->issuer, '/')) {
            throw new OidcConfigurationException('issuer');
        }

        return $config;
    }
}
