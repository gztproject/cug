<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Map\Geocoder;
use App\Map\GeocoderUnavailable;
use App\Map\MapSettings;
use App\Repository\VenueRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

final class MapController extends AppController
{
    /** Every venue on a map. The browser sorts them by distance itself, so nobody's location comes here. */
    #[Route('/venues/map', name: 'app_venue_map', methods: ['GET'])]
    public function map(VenueRepository $venues, ClockInterface $clock): Response
    {
        return $this->render('venue/map.html.twig', [
            'places' => $venues->findPlaces($this->currentUser(), $clock->now()),
            'without_location' => $venues->countWithoutLocation($this->currentUser()),
        ]);
    }

    /** What an address in the form of a venue is on the map. Changes nothing. */
    #[Route('/venues/locate', name: 'app_venue_locate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function locate(Request $request, Geocoder $geocoder, MapSettings $maps, #[Target('lookup.limiter')] RateLimiterFactoryInterface $limiter): JsonResponse
    {
        if (!$maps->enabled) {
            throw $this->createNotFoundException();
        }
        if (!$limiter->create($this->currentUser()->getUserIdentifier())->consume()->isAccepted()) {
            return $this->json(['found' => null], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $given = static fn (string $field): string => $request->request->getString($field);
        try {
            $found = $geocoder->locate($given('name'), $given('address'), $given('postalCode'), $given('city'), $given('country'), $request->getLocale());
        } catch (GeocoderUnavailable) {
            return $this->json(['found' => null], Response::HTTP_BAD_GATEWAY);
        }

        return $this->json(['found' => $found]);
    }
}
