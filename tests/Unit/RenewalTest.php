<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\Oidc\Renewal;
use Drenso\OidcBundle\OidcUrlFetcher;
use Drenso\OidcBundle\Security\Exception\OidcAuthenticationException;
use PHPUnit\Framework\TestCase;

final class RenewalTest extends TestCase
{
    /**
     * The library has one exception for "the provider says no" and "nobody answered", and only its words tell them
     * apart. Somebody who stays signed in is put out by the first and goes on after the second, so a new version
     * that words it differently has to be noticed here.
     */
    public function testTheLibraryStillSaysWhenNobodyAnswered(): void
    {
        try {
            // Nothing listens on the port for throwing things away.
            new OidcUrlFetcher()->fetchUrl('http://127.0.0.1:9/token', ['grant_type' => 'refresh_token']);
            self::fail('Something answered.');
        } catch (OidcAuthenticationException $exception) {
            self::assertStringStartsWith(Renewal::NOT_CONNECTED, $exception->getMessage());
        }
    }
}
