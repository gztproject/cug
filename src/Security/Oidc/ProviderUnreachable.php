<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Security\Oidc;

/** Nobody answered, so nothing is known about the person: neither that they may come in, nor that they may not. */
final class ProviderUnreachable extends \RuntimeException
{
}
