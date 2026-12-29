<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Contracts\HttpClient\ResponseInterface;

/** Stands in for every server that the site asks, so that no test leaves this computer. */
final class FakeInternet
{
    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        return match (parse_url($url, \PHP_URL_HOST)) {
            'gdtf-share.com' => FakeGdtfShare::answer($method, $url, $options),
            FakeCalendars::HOST, 'calendar.google.com' => FakeCalendars::answer($url, $options),
            FakePushService::HOST => FakePushService::answer($url, $options),
            default => new FakeGeocoder()($method, $url, $options),
        };
    }
}
