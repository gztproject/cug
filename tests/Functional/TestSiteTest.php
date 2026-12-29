<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;

/** An installation that is only for trying things out says so. */
final class TestSiteTest extends AppTestCase
{
    public function testTheRealOneSaysNothing(): void
    {
        self::assertCount(0, $this->get('/login')->filter('.test-site'));
        self::assertSame('CUG', $this->manifest()['name']);
    }

    public function testEveryPageOfATestSiteSaysSo(): void
    {
        $this->restartWith(['TEST_SITE' => 'true', 'REAL_SITE_URL' => 'https://pravi.example.org/']);
        $user = $this->user('nina', ['sever' => CrewRole::Administrator], admin: true);
        $banner = $this->get('/login')->filter('.test-site');
        self::assertStringContainsString('To je testna različica', $banner->text());
        self::assertSame('https://pravi.example.org/', $banner->filter('a')->attr('href'));
        self::assertStringContainsString('pravi.example.org', $banner->filter('a')->text());
        self::assertSame('CUG test', $this->manifest()['name'], 'Next to the real one on the same phone.');

        $this->signInToAdminView($user);
        foreach (['/', '/venues/new', '/admin/user', '/no-such-page'] as $path) {
            self::assertCount(1, $this->get($path)->filter('.test-site'), $path);
        }
    }

    public function testItsOwnText(): void
    {
        $this->restartWith(['TEST_SITE' => '1', 'TEST_SITE_TEXT' => 'V petek vse <pobrišemo>.', 'REAL_SITE_URL' => 'javascript:alert(1)']);
        $banner = $this->get('/login')->filter('.test-site');

        self::assertStringContainsString('V petek vse <pobrišemo>.', $banner->text());
        self::assertCount(0, $banner->filter('a'), 'Only to a page.');
    }

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        $this->client->request('GET', '/manifest.webmanifest');
        self::assertResponseIsSuccessful();
        /** @var array<string, mixed> $manifest */
        $manifest = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $manifest;
    }
}
