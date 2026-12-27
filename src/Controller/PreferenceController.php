<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\EventListener\UserLocaleListener;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Language and theme, also for people who have yet to sign in. */
final class PreferenceController extends AbstractController
{
    /** @param list<string> $locales */
    #[Route('/preferences/{name}/{value}', name: 'app_preference', requirements: ['name' => 'language|theme'], methods: ['POST'])]
    #[IsCsrfTokenValid('preference')]
    public function __invoke(Request $request, string $name, string $value, EntityManagerInterface $entityManager, #[Autowire('%kernel.enabled_locales%')] array $locales): Response
    {
        if (!\in_array($value, 'theme' === $name ? ['dark', 'light'] : $locales, true)) {
            throw $this->createNotFoundException();
        }

        $user = $this->getUser();
        if ('language' === $name && $user instanceof User) {
            $user->setLocale($value);
            $entityManager->flush();
        }

        // Only to a page of this site: "//example.org" and "/\example.org" would leave it.
        $target = $request->request->getString('target');
        $response = $this->redirect(1 === preg_match('#^/(?![/\\\\])[^\\\\\r\n]*$#D', $target) ? $target : $this->generateUrl('app_home'), Response::HTTP_SEE_OTHER);
        $response->headers->setCookie(Cookie::create('theme' === $name ? 'theme' : UserLocaleListener::COOKIE, $value, new \DateTimeImmutable('+1 year'), secure: $request->isSecure()));

        return $response;
    }
}
