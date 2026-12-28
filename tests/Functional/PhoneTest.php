<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;
use App\Tests\Support\SampleFiles;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;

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
        self::assertSame(['CUG', 'sl', 'standalone', '/', '/'], [$manifest['name'], $manifest['lang'], $manifest['display'], $manifest['scope'], $manifest['start_url']]);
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

    /** Only whoever turns it on keeps pages, see assets/kept.js. */
    public function testWhatEveryPhoneKeepsIsTheSameForEverybody(): void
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
        self::assertCount(4, $files);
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

    public function testSigningOutClearsWhatThePhoneKeeps(): void
    {
        $user = $this->user('nina', ['sever' => CrewRole::Editor]);
        $this->signIn($user);
        $page = $this->get('/account');
        self::assertSame($user->getId()->toRfc4122(), $page->filter('body')->attr('data-user'), 'So that somebody else on the same phone never sees it.');
        $this->client->submit($page->filter('form[action="/logout"][data-controller="signout"]')->form());
        self::assertSame('"storage"', $this->client->getResponse()->headers->get('Clear-Site-Data'));
    }

    /** Photos wait on the phone. The server only offers the places that somebody can see. */
    public function testWaitingFilesCanOnlyGoWhereTheirOwnerMayPutThem(): void
    {
        $north = $this->user('sever', ['sever' => CrewRole::Editor]);
        $south = $this->user('jug', ['jug' => CrewRole::Editor]);
        $shared = $this->venue($north, 'sever', true, 'Skupna dvorana');
        $secret = $this->venue($north, 'sever', false, 'Dvorana ekipe');
        $show = $this->show($north, 'sever', false, 'Skrivna predstava');
        $performance = $this->performance($show, $shared, new \DateTimeImmutable('+3 days')->format('Y-m-d'));

        $this->signIn($north);
        $places = $this->get('/waiting')->filter('template option')->each(static fn (Crawler $option): string => (string) $option->attr('value'));
        self::assertSame(['', '/performances/'.$performance->getId().'/files/new', '/venues/'.$secret->getId().'/files/new', '/venues/'.$shared->getId().'/files/new', '/shows/'.$show->getId().'/files/new'], $places);
        foreach (\array_slice($places, 1) as $place) {
            $this->get($place.'?kind=photo');
            self::assertResponseIsSuccessful($place);
        }

        $this->signIn($south);
        self::assertSame(['', '/venues/'.$shared->getId().'/files/new'], $this->get('/waiting')->filter('template option')->each(static fn (Crawler $option): string => (string) $option->attr('value')));
    }

    /** The service worker takes shared files. If it isn't there, they aren't stored without anybody saying where. */
    public function testSharingWithoutTheServiceWorkerStoresNothing(): void
    {
        self::assertSame('/share', ((array) $this->manifest()['share_target'])['action']);
        $this->signIn($this->user('nina', ['sever' => CrewRole::Editor]));
        $before = $this->fingerprint();
        $this->client->request('POST', '/share', files: ['files' => [SampleFiles::upload('oder.jpg', SampleFiles::photo())]]);
        self::assertResponseRedirects('/waiting', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash', 'ni bilo mogoče sprejeti');
        self::assertSame($before, $this->fingerprint());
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
