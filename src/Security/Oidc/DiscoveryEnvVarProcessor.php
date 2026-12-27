<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;

/** Turns the issuer into the address of its discovery document: %env(oidc_discovery:OIDC_ISSUER)%. */
final class DiscoveryEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        $issuer = $getEnv($name);

        return \is_string($issuer) && '' !== $issuer ? rtrim($issuer, '/').'/.well-known/openid-configuration' : '';
    }

    public static function getProvidedTypes(): array
    {
        return ['oidc_discovery' => 'string'];
    }
}
