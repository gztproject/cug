<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\OAuth;

use App\Entity\ConnectedDevice;
use App\Entity\DeviceToken;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\AccessTokenManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\AuthorizationCodeManagerInterface;
use League\Bundle\OAuth2ServerBundle\Manager\RefreshTokenManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\AccessToken;
use League\Bundle\OAuth2ServerBundle\Model\RefreshToken;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Knows which phone each token belongs to, and decides whether a refresh token is still good.
 *
 * A token can be used once, with one exception. In a basement with bad reception the answer that
 * carries the next token gets lost, and the phone can only try again with the old one. That works
 * until the next token has been used; after that, the old one must be a copy, and the phone is
 * signed out. The same goes for a lost token that turns up after the phone went on without it.
 */
#[AsDecorator('league.oauth2_server.repository.refresh_token')]
final class DeviceRegistry implements RefreshTokenRepositoryInterface
{
    /** For an app that renews twice at the same moment, in seconds. */
    private const int GRACE = 60;

    private ?DeviceToken $replacing = null;

    public function __construct(
        private readonly RefreshTokenRepositoryInterface $inner,
        private readonly EntityManagerInterface $entityManager,
        private readonly AccessTokenManagerInterface $accessTokens,
        private readonly RefreshTokenManagerInterface $refreshTokens,
        private readonly AuthorizationCodeManagerInterface $codes,
        private readonly RequestStack $requests,
        private readonly ClockInterface $clock,
        #[Autowire(env: 'int:DEVICE_LIFETIME_DAYS')]
        private readonly int $lifetime,
    ) {
    }

    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return $this->inner->getNewRefreshToken();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $this->inner->persistNewRefreshToken($refreshTokenEntity);

        $device = $this->replacing?->getDevice() ?? $this->connect($refreshTokenEntity);
        $this->entityManager->persist(new DeviceToken(
            $refreshTokenEntity->getIdentifier(),
            $refreshTokenEntity->getAccessToken()->getIdentifier(),
            $device,
            $this->replacing,
            $this->clock->now(),
        ));
        $this->entityManager->flush();
        $this->replacing = null;
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        $token = $this->entityManager->find(DeviceToken::class, $tokenId);
        if (null === $token) {
            return;
        }
        $now = $this->clock->now();
        $token->replaced($now);
        $token->getDevice()->used($now);
        $this->entityManager->flush();
        $this->replacing = $token;
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        $token = $this->entityManager->find(DeviceToken::class, $tokenId);
        if (null === $token || $this->inner->isRefreshTokenRevoked($tokenId) || !$token->getDevice()->getUser()->isActive()) {
            return true;
        }
        $now = $this->clock->now();
        if ($token->getDevice()->getConnectedAt() < $this->oldest()) {
            return true;
        }
        if ($this->isAnotherInItsPlace($token)) {
            $this->disconnect($token->getDevice());

            return true;
        }
        $replacedAt = $token->getReplacedAt();
        if (null === $replacedAt || $now->getTimestamp() - $replacedAt->getTimestamp() <= self::GRACE || !$this->isSuccessorInUse($token)) {
            return false;
        }
        $this->disconnect($token->getDevice());

        return true;
    }

    /** Notes that a phone used its access token. False when that token belongs to no phone. */
    public function seen(string $accessTokenId): bool
    {
        $token = $this->entityManager->getRepository(DeviceToken::class)->findOneBy(['accessToken' => $accessTokenId]);
        if (null === $token) {
            return false;
        }
        if ($this->isAnotherInItsPlace($token)) {
            $this->disconnect($token->getDevice());

            return false;
        }
        $now = $this->clock->now();
        $token->confirmed($now);
        $token->getDevice()->used($now);
        $this->entityManager->flush();

        return true;
    }

    public function findByAccessToken(string $accessTokenId): ?ConnectedDevice
    {
        return $this->entityManager->getRepository(DeviceToken::class)->findOneBy(['accessToken' => $accessTokenId])?->getDevice();
    }

    /** @return list<ConnectedDevice> the ones that can still get in, last used first */
    public function devicesOf(User $user): array
    {
        /** @var list<ConnectedDevice> $devices */
        $devices = $this->entityManager->createQuery('SELECT d FROM '.ConnectedDevice::class.' d WHERE d.user = :user AND d.connectedAt >= :oldest ORDER BY d.lastUsedAt DESC, d.id DESC')
            ->execute(['user' => $user, 'oldest' => $this->oldest()]);

        return $devices;
    }

    /** Works at once, also for the access token that the phone still has. */
    public function disconnect(ConnectedDevice $device): void
    {
        $this->entityManager->getConnection()->transactional(function () use ($device): void {
            foreach ([RefreshToken::class => 'refreshToken', AccessToken::class => 'accessToken'] as $class => $field) {
                $this->entityManager->createQuery(\sprintf('DELETE FROM %s o WHERE o.identifier IN (SELECT t.%s FROM %s t WHERE t.device = :device)', $class, $field, DeviceToken::class))
                    ->execute(['device' => $device]);
            }
            $this->entityManager->createQuery('DELETE FROM '.ConnectedDevice::class.' d WHERE d = :device')->execute(['device' => $device]);
        });
    }

    public function disconnectAll(User $user): void
    {
        foreach ($this->entityManager->getRepository(ConnectedDevice::class)->findBy(['user' => $user]) as $device) {
            $this->disconnect($device);
        }
    }

    private function connect(RefreshTokenEntityInterface $refreshToken): ConnectedDevice
    {
        $this->forgetExpired();

        $accessToken = $refreshToken->getAccessToken();
        $user = $this->entityManager->find(User::class, Uuid::fromString((string) $accessToken->getUserIdentifier()))
            ?? throw OAuthServerException::invalidGrant();
        // Optional, and shown to nobody but this user: "Telefon na odru".
        $name = $this->requests->getMainRequest()?->request->all()['device_name'] ?? null;
        $name = \is_string($name) ? trim((string) preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', $name)) : '';
        $device = new ConnectedDevice($user, mb_substr($accessToken->getClient()->getName(), 0, 128), '' === $name ? null : mb_substr($name, 0, 60), $this->clock->now());
        $this->entityManager->persist($device);

        return $device;
    }

    private function forgetExpired(): void
    {
        $this->refreshTokens->clearExpiredTokens();
        $this->accessTokens->clearExpiredTokens();
        $this->codes->clearExpiredTokens();
        $this->entityManager->createQuery('DELETE FROM '.ConnectedDevice::class.' d WHERE d.connectedAt < :oldest')->execute(['oldest' => $this->oldest()]);
    }

    private function oldest(): \DateTimeImmutable
    {
        return $this->clock->now()->modify('-'.$this->lifetime.' days');
    }

    /** Whether the phone got a second token for the same old one later or earlier, and uses that. */
    private function isAnotherInItsPlace(DeviceToken $token): bool
    {
        if (null === $token->getPrevious()) {
            return false;
        }

        return 0 < $this->entityManager->createQuery('SELECT COUNT(t.refreshToken) FROM '.DeviceToken::class.' t WHERE t.previous = :previous AND t.confirmedAt IS NOT NULL AND (t.issuedAt < :before OR t.issuedAt > :after)')
            ->setParameter('previous', $token->getPrevious())
            ->setParameter('before', $token->getIssuedAt()->modify('-'.self::GRACE.' seconds'))
            ->setParameter('after', $token->getIssuedAt()->modify('+'.self::GRACE.' seconds'))
            ->getSingleScalarResult();
    }

    private function isSuccessorInUse(DeviceToken $token): bool
    {
        return 0 < $this->entityManager->createQuery('SELECT COUNT(t.refreshToken) FROM '.DeviceToken::class.' t WHERE t.previous = :token AND t.confirmedAt IS NOT NULL')
            ->setParameter('token', $token)->getSingleScalarResult();
    }
}
