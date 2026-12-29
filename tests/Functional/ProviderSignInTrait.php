<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\FakeIdentityProvider;

/** To the identity provider of the tests and back, as a browser goes. */
trait ProviderSignInTrait
{
    /** @param array<string, mixed> $claims */
    private function signInAtProvider(array $claims, string $path = '/login/oidc'): void
    {
        $this->client->getCookieJar()->clear();
        $this->backFromProvider($this->startAtProvider($path), $claims);
    }

    /** @return array<string, string> what the browser takes to the provider */
    private function startAtProvider(string $path = '/login/oidc'): array
    {
        $this->get($path);
        $target = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('https://auth.example.org/authorize?', $target);
        parse_str((string) parse_url($target, \PHP_URL_QUERY), $query);
        $query = array_map(static fn (mixed $value): string => \is_string($value) ? $value : '', $query);
        FakeIdentityProvider::$nonce = $query['nonce'];
        FakeIdentityProvider::$codeChallenge = $query['code_challenge'];
        FakeIdentityProvider::$scope = $query['scope'];

        return array_combine(array_map(strval(...), array_keys($query)), $query);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed>  $claims
     */
    private function backFromProvider(array $query, array $claims): void
    {
        FakeIdentityProvider::$claims = $claims;
        $this->get('/login/oidc/callback?code=good-code&state='.rawurlencode($query['state']));
    }
}
