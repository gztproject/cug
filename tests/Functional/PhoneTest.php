<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;
use Symfony\Component\BrowserKit\Cookie;

/** The site as an app on a phone. */
final class PhoneTest extends AppTestCase
{
    public function testAPhoneCanInstallIt(): void
    {
        $page = $this->get('/login');
        self::assertSame('/manifest.webmanifest', $page->filter('link[rel="manifest"]')->attr('href'));
        self::assertResourceExists((string) $page->filter('link[rel="apple-touch-icon"]')->attr('href'));

        $manifest = $this->manifest();
        self::assertResponseHeaderSame('Content-Type', 'application/manifest+json');
        self::assertSame(['CUG', 'sl', 'standalone', '/', '/venues/map'], [$manifest['name'], $manifest['lang'], $manifest['display'], $manifest['scope'], $manifest['start_url']]);
        /** @var list<array{src: string, sizes: string, type: string, purpose: string}> $icons */
        $icons = $manifest['icons'];
        $found = [];
        foreach ($icons as $icon) {
            $file = self::assertResourceExists($icon['src']);
            if ('image/png' === $icon['type']) {
                $size = getimagesizefromstring($file);
                self::assertIsArray($size);
                self::assertSame($icon['sizes'], $size[0].'x'.$size[1]);
                $found[] = $icon['purpose'].' '.$icon['sizes'];
            }
        }
        self::assertSame(['any 192x192', 'any 512x512', 'maskable 192x192', 'maskable 512x512'], $found, 'What Android asks for.');

        $this->client->getCookieJar()->set(new Cookie('language', 'en'));
        $this->client->getCookieJar()->set(new Cookie('theme', 'light'));
        $light = $this->manifest();
        self::assertSame('en', $light['lang']);
        self::assertNotSame($manifest['theme_color'], $light['theme_color']);
    }

    public function testNothingPrivateStaysOnThePhone(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->signIn($user);
        $worker = $this->content('/service-worker.js');
        self::assertResponseHeaderSame('Content-Type', 'text/javascript; charset=UTF-8');
        self::assertStringContainsString('no-cache', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        preg_match('/^const FILES = (\[.*\]);$/m', $worker, $found);
        /** @var list<string> $files */
        $files = json_decode($found[1] ?? '', flags: \JSON_THROW_ON_ERROR);
        self::assertSame('/offline', array_shift($files));
        self::assertCount(3, $files);
        array_map(self::assertResourceExists(...), $files);

        $signedIn = $this->content('/offline');
        self::assertSelectorTextSame('h1', 'Ni povezave');
        self::assertSelectorExists('main a[href=""]');
        self::assertStringNotContainsStringIgnoringCase('nina', $signedIn);
        $this->client->getCookieJar()->clear();
        self::assertSame($signedIn, $this->content('/offline'), 'The same page for everybody.');
    }

    public function testAnotherLanguageRenewsWhatThePhoneKeeps(): void
    {
        $before = $this->content('/service-worker.js');
        self::assertSame($before, $this->content('/service-worker.js'), 'Otherwise every page would renew it.');

        $this->client->getCookieJar()->set(new Cookie('language', 'en'));
        self::assertNotSame($before, $this->content('/service-worker.js'));
        $this->get('/offline');
        self::assertSelectorTextSame('h1', 'No connection');
    }

    public function testSomebodyWithoutACrewGetsItToo(): void
    {
        $this->signIn($this->user('nina'));
        foreach (['/manifest.webmanifest', '/service-worker.js', '/offline'] as $path) {
            $this->get($path);
            self::assertResponseIsSuccessful($path);
        }
    }

    /** @return array<mixed> */
    private function manifest(): array
    {
        return (array) json_decode($this->content('/manifest.webmanifest'), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function content(string $path): string
    {
        $this->get($path);
        self::assertResponseIsSuccessful();

        return (string) $this->client->getResponse()->getContent();
    }

    private static function assertResourceExists(string $url): string
    {
        $file = \dirname(__DIR__, 2).preg_replace('~-[\w-]{7}(\.\w+)$~', '$1', $url);
        self::assertFileExists($file, $url);

        return (string) file_get_contents($file);
    }
}
