<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Entity\PushDevice;
use App\Entity\User;
use App\Repository\PushDeviceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sends notifications to the devices on which somebody turned them on (Web Push, RFC 8030).
 *
 * They go through whoever makes the browser: Google, Mozilla, Apple or Microsoft. Those see that
 * this site sends something and when, but not what, because it is encrypted for the device.
 */
final readonly class Pusher
{
    /** A phone that is off for a weekend still gets it. */
    private const int KEEP_FOR = 3 * 86400;

    public function __construct(
        private PushDeviceRepository $devices,
        private EntityManagerInterface $entityManager,
        private SiteKey $key,
        private LoggerInterface $logger,
        // A browser says where to send, so it must not be able to point into our own network.
        #[Autowire(service: 'app.public_http_client')]
        private HttpClientInterface $httpClient,
        #[Autowire('%env(DEFAULT_URI)%')]
        private string $site,
    ) {
    }

    /** @return int how many devices it was handed over for */
    public function send(User $user, News $news): int
    {
        $devices = [];
        foreach ($user->isActive() ? $this->devices->findOf($user) : [] as $device) {
            $devices[$device->getEndpoint()] = $device;
        }
        if ([] === $devices) {
            return 0;
        }

        $http = new Psr18Client($this->httpClient->withOptions(['timeout' => 8, 'max_duration' => 10, 'max_redirects' => 0]));
        // Without a logger, its advice about faster mathematics is an error in development.
        $push = new WebPush(['VAPID' => ['subject' => $this->site, 'pem' => $this->key->private()]], ['TTL' => self::KEEP_FOR], $http, $http, $http, logger: new NullLogger());
        $sent = 0;
        foreach ($devices as $device) {
            $sent += $this->sendTo($push, $device, $news) ? 1 : 0;
        }
        $this->entityManager->flush();

        return $sent;
    }

    private function sendTo(WebPush $push, PushDevice $device, News $news): bool
    {
        try {
            $report = $push->sendOneNotification(
                new Subscription($device->getEndpoint(), $device->getPublicKey(), $device->getAuthToken(), ContentEncoding::aes128gcm),
                $news->toJson(),
            );
        } catch (\Throwable $error) {
            // Such as keys that aren't any. Without its text, which can hold the address.
            $this->logger->warning('A notification could not be made: {kind}', ['kind' => $error::class]);

            return false;
        }
        if ($report->isSuccess()) {
            return true;
        }
        if ($report->isSubscriptionExpired()) {
            // Turned off in the browser, or signed out.
            $this->entityManager->remove($device);
        } else {
            $this->logger->warning('{host} didn\'t take a notification: {status}', [
                'host' => parse_url($device->getEndpoint(), \PHP_URL_HOST),
                'status' => $report->getResponse()?->getStatusCode() ?? 'no answer',
            ]);
        }

        return false;
    }
}
