<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\Presenter;
use App\Entity\CrewMembership;
use App\OAuth\DeviceRegistry;
use League\Bundle\OAuth2ServerBundle\Security\Authentication\Token\OAuth2Token;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class MeController extends ApiController
{
    #[Route('/api/v1/me', name: 'api_me', methods: ['GET'])]
    public function me(TokenStorageInterface $tokens, DeviceRegistry $devices): JsonResponse
    {
        $user = $this->currentUser();
        $token = $tokens->getToken();
        \assert($token instanceof OAuth2Token);
        $device = $devices->findByAccessToken($token->getCredentials());
        \assert(null !== $device);

        return $this->answer([
            ...$this->presenter->user($user),
            'crews' => array_map(static fn (CrewMembership $membership): array => [
                'id' => $membership->getCrew()->getId()->toRfc4122(),
                'name' => $membership->getCrew()->getName(),
                'role' => $membership->getRole()->value,
            ], array_values($user->getMemberships()->toArray())),
            'scopes' => $token->getScopes(),
            'device' => ['id' => $device->getId()->toRfc4122(), 'name' => $device->getName(), 'connected_at' => Presenter::time($device->getConnectedAt())],
        ]);
    }

    /** Signing out in the app. */
    #[Route('/api/v1/me/device', name: 'api_me_disconnect', methods: ['DELETE'])]
    public function disconnect(TokenStorageInterface $tokens, DeviceRegistry $devices): Response
    {
        $token = $tokens->getToken();
        \assert($token instanceof OAuth2Token);
        $device = $devices->findByAccessToken($token->getCredentials());
        if (null !== $device) {
            $devices->disconnect($device);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
