<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\ConnectedDevice;
use App\OAuth\DeviceRegistry;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class DeviceController extends AppController
{
    #[Route('/account/devices/{id:device}/disconnect', name: 'app_device_disconnect', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function __invoke(ConnectedDevice $device, DeviceRegistry $devices): Response
    {
        if ($device->getUser() !== $this->currentUser()) {
            throw $this->createNotFoundException();
        }
        $devices->disconnect($device);
        $this->addFlash('success', 'account.device_disconnected');

        return $this->redirectToRoute('app_account', ['_fragment' => 'devices'], Response::HTTP_SEE_OTHER);
    }
}
