<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Service\TestSite;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Asset\Packages;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/** What a phone needs to keep the site as an app. None of it says anything about whoever is signed in. */
final class PhoneController extends AbstractController
{
    public function __construct(
        private readonly Packages $assets,
    ) {
    }

    #[Route('/manifest.webmanifest', name: 'app_phone_manifest', methods: ['GET'])]
    public function manifest(Request $request, TranslatorInterface $translator, TestSite $testSite): JsonResponse
    {
        $ground = 'light' === $request->cookies->get('theme') ? '#f2f3f4' : '#14161a';
        $icon = fn (string $name, string $sizes, string $type, string $purpose): array => ['src' => $this->assets->getUrl('images/'.$name), 'sizes' => $sizes, 'type' => $type, 'purpose' => $purpose];
        $shortcut = fn (string $text, string $route): array => ['name' => $translator->trans($text), 'url' => $this->generateUrl($route)];

        return new JsonResponse([
            'id' => $this->generateUrl('app_home'),
            'name' => $testSite->name(),
            'short_name' => $testSite->name(),
            'description' => $translator->trans('phone.description'),
            'lang' => $request->getLocale(),
            'start_url' => $this->generateUrl('app_home'),
            'scope' => $this->generateUrl('app_home'),
            'display' => 'standalone',
            'background_color' => $ground,
            'theme_color' => $ground,
            'icons' => [
                $icon('icon.svg', 'any', 'image/svg+xml', 'any'),
                $icon('icon-192.png', '192x192', 'image/png', 'any'),
                $icon('icon-512.png', '512x512', 'image/png', 'any'),
                $icon('icon-maskable-192.png', '192x192', 'image/png', 'maskable'),
                $icon('icon-maskable-512.png', '512x512', 'image/png', 'maskable'),
            ],
            // In the menu for sharing on Android. The service worker takes the files in.
            'share_target' => [
                'action' => $this->generateUrl('app_share'),
                'method' => 'POST',
                'enctype' => 'multipart/form-data',
                'params' => ['files' => [['name' => 'files', 'accept' => ['image/*', 'application/pdf']]]],
            ],
            'shortcuts' => [
                $shortcut('nav.venues', 'app_venue_index'),
                $shortcut('map.link', 'app_venue_map'),
                $shortcut('nav.shows', 'app_show_index'),
            ],
        ], headers: ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache']);
    }

    /** A new version, language or theme makes a different script, and so the phone gets the page for "no connection" again. */
    #[Route('/service-worker.js', name: 'app_phone_worker', methods: ['GET'])]
    public function worker(Request $request, TestSite $testSite, #[Autowire(env: 'APP_VERSION')] string $version): Response
    {
        $files = [
            $this->generateUrl('app_phone_offline'),
            $this->assets->getUrl('styles/app.css'),
            $this->assets->getUrl('vendor/@fontsource-variable/inter/index.css'),
            $this->assets->getUrl('images/icon.svg'),
            $this->assets->getUrl('offline.js'),
        ];
        // The page for "no connection" shows it too.
        $banner = json_encode($testSite, \JSON_THROW_ON_ERROR);
        $theme = 'light' === $request->cookies->get('theme') ? 'light' : 'dark';

        return $this->render('phone/service_worker.js.twig', [
            'files' => $files,
            'name' => $testSite->name(),
            'icon' => $this->assets->getUrl('images/icon-192.png'),
            'badge' => $this->assets->getUrl('images/badge.png'),
            'key' => hash('xxh128', implode("\n", [$version, $request->getLocale(), $theme, $banner, ...$files])),
        ], new Response(headers: ['Content-Type' => 'text/javascript; charset=UTF-8', 'Cache-Control' => 'no-cache']));
    }

    #[Route('/offline', name: 'app_phone_offline', methods: ['GET'])]
    public function offline(): Response
    {
        return $this->render('phone/offline.html.twig');
    }
}
