<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Security\Oidc\OidcIdentityReader;
use App\Security\Oidc\OidcSettings;
use Drenso\OidcBundle\OidcClientInterface;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class OidcIdentityReaderTest extends TestCase
{
    /** The reason ends up in the log, and anybody can open that address with anything in it. */
    #[TestWith(['access_denied', 'The provider answered with the error "access_denied".'])]
    #[TestWith(["x\nfake log line", 'The provider answered with the error "unknown".'])]
    #[TestWith(["access_denied\n", 'The provider answered with the error "unknown".'])]
    public function testTheProvidersErrorCodeIsNamed(string $error, string $message): void
    {
        $client = $this->createMock(OidcClientInterface::class);
        $client->expects(self::never())->method('authenticate');
        $reader = new OidcIdentityReader($client, new OidcSettings(true, '', 'https://auth.example.org/', 'us', 'groups', '', 'crew=member'));

        $this->expectExceptionObject(new \UnexpectedValueException($message));
        $reader->readCallback(new Request(['error' => $error, 'error_description' => 'free text']));
    }
}
