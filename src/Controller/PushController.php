<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\PushDevice;
use App\Push\News;
use App\Push\Pusher;
use App\Push\SiteKey;
use App\Repository\PushDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Turns notifications on and off for the browser that asks, see assets/push.js. */
final class PushController extends AppController
{
    /** Nobody has more, and a browser that forgets its address every day mustn't fill the table. */
    private const int MOST_DEVICES = 10;

    public function __construct(
        private readonly PushDeviceRepository $devices,
        private readonly EntityManagerInterface $entityManager,
        #[Target('push.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/notifications/key', name: 'app_push_key', methods: ['GET'])]
    public function key(SiteKey $key, CsrfTokenManagerInterface $tokens): JsonResponse
    {
        return new JsonResponse(['key' => $key->public(), 'token' => $tokens->getToken(self::ACTION_TOKEN)->getValue()], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('/notifications/on', name: 'app_push_on', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function on(Request $request, ClockInterface $clock): Response
    {
        $this->limit();
        $endpoint = $request->request->getString('endpoint');
        $publicKey = $request->request->getString('public_key');
        $authToken = $request->request->getString('auth_token');
        if (\strlen($endpoint) > PushDevice::LONGEST_ENDPOINT || 1 !== preg_match('~^https://[^\s/@]+/\S*$~', $endpoint)
            || 65 !== self::length($publicKey) || 16 !== self::length($authToken)) {
            throw new BadRequestHttpException();
        }
        $device = $this->devices->findByEndpoint($endpoint) ?? new PushDevice($endpoint);
        $device->belongTo($this->currentUser(), $publicKey, $authToken, $clock->now());
        $this->entityManager->persist($device);
        $this->entityManager->flush();
        foreach (\array_slice($this->devices->findOf($this->currentUser()), self::MOST_DEVICES) as $old) {
            $this->entityManager->remove($old);
        }
        $this->entityManager->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/notifications/off', name: 'app_push_off', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function off(Request $request): Response
    {
        $device = $this->devices->findByEndpoint($request->request->getString('endpoint'));
        if ($device?->getUser() === $this->currentUser()) {
            $this->entityManager->remove($device);
            $this->entityManager->flush();
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** To all devices of the user, so that they see whether it works. */
    #[Route('/notifications/test', name: 'app_push_test', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function test(Pusher $pusher, TranslatorInterface $translator): JsonResponse
    {
        $this->limit();
        $sent = $pusher->send($this->currentUser(), new News($translator->trans('push.test_title'), $translator->trans('push.test_text'), $this->generateUrl('app_account'), 'test'));

        return new JsonResponse(['sent' => $sent]);
    }

    private function limit(): void
    {
        if (!$this->limiter->create($this->currentUser()->getUserIdentifier())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }
    }

    /** @return int of what is written in base64 for addresses, in bytes; 0 when it isn't that */
    private static function length(string $encoded): int
    {
        return 1 === preg_match('/^[\w-]{1,100}={0,2}$/', $encoded) ? \strlen((string) base64_decode(strtr($encoded, '-_', '+/'), true)) : 0;
    }
}
