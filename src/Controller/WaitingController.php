<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Repository\PerformanceRepository;
use App\Repository\ShowRepository;
use App\Repository\VenueRepository;
use App\Service\RecordPresenter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Photos and files that wait on a phone, see assets/waiting.js. The server never sees them before
 * they are sent; it only says where they could belong.
 */
final class WaitingController extends AppController
{
    private const int COMING = 6;

    #[Route('/waiting', name: 'app_waiting', methods: ['GET'])]
    public function index(PerformanceRepository $performances, VenueRepository $venues, ShowRepository $shows, RecordPresenter $presenter, SiteTime $time): Response
    {
        $user = $this->currentUser();
        $places = ['waiting.coming' => [], 'nav.venues' => [], 'nav.shows' => []];
        foreach ($performances->findComing($user, $time->today(), self::COMING) as $performance) {
            $places['waiting.coming'][$this->generateUrl('app_performance_attachment_new', ['id' => $performance->getId()])] = \sprintf('%s, %s', $performance->getShow()->getTitle(), $presenter->whereAndWhen($performance));
        }
        foreach ($venues->findAllVisibleTo($user) as $venue) {
            $places['nav.venues'][$this->generateUrl('app_venue_attachment_new', ['id' => $venue->getId()])] = implode(', ', array_filter([$venue->getName(), $venue->getCity()]));
        }
        foreach ($shows->findAllVisibleTo($user) as $show) {
            $places['nav.shows'][$this->generateUrl('app_show_attachment_new', ['id' => $show->getId()])] = $show->getTitle();
        }

        return $this->render('phone/waiting.html.twig', ['places' => array_filter($places)]);
    }

    /** The service worker on the phone answers this and keeps the files. They only come here if it isn't there, and nothing is stored then. */
    #[Route('/share', name: 'app_share', methods: ['GET', 'POST'])]
    public function share(): Response
    {
        $this->addFlash('error', 'waiting.not_received');

        return $this->redirectToRoute('app_waiting', status: Response::HTTP_SEE_OTHER);
    }
}
