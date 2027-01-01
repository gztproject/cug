<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Entity\Attachment;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\Venue;
use App\Equipment\EquipmentTree;
use App\Patch\PatchManager;
use App\Repository\AssignmentRepository;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\EquipmentItemRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Security\Permission;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A venue on paper, or one performance at it. Only what the person sees themselves.
 *
 * The venue's sheet has no shows: it gets passed around, and those are a crew's own. The sheet of a performance
 * is for the crew that goes there, and says so.
 */
final class VenueSheetController extends AppController
{
    /** What can be left out, and whether it is on the sheet to begin with. */
    private const array PARTS = ['contacts' => true, 'equipment' => true, 'patches' => false, 'photos' => false];
    /** For a performance the house's equipment is one tick away, and who works comes first. */
    private const array PARTS_OF_A_PERFORMANCE = ['people' => true, 'contacts' => true, 'equipment' => false, 'patches' => false, 'photos' => false];

    public function __construct(
        private readonly ContactRepository $contacts,
        private readonly EquipmentItemRepository $equipment,
        private readonly PatchRepository $patches,
        private readonly PatchManager $patchManager,
        private readonly AttachmentRepository $attachments,
    ) {
    }

    #[Route('/venues/{id:venue}/sheet', name: 'app_venue_sheet', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function __invoke(Request $request, Venue $venue): Response
    {
        return $this->render('venue/sheet.html.twig', $this->sheet($venue, self::chosen($request, self::PARTS)));
    }

    /** What somebody needs on the day: when, where, with whom, whom to call and what went wrong the last time. */
    #[Route('/performances/{id:performance}/sheet', name: 'app_performance_sheet', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    public function performance(Request $request, Performance $performance, AssignmentRepository $assignments, PerformanceRepository $performances, SiteTime $time): Response
    {
        $crew = $performance->getShow()->getCrew();
        // Who works is for the crew alone, as on the page of the performance.
        $seesPeople = null !== $crew && \in_array($crew, $this->currentUser()->getCalendarCrews(), true);
        $venue = $performance->getVenue();
        // All but the people comes from the venue.
        $parts = self::chosen($request, array_filter(self::PARTS_OF_A_PERFORMANCE, static fn (string $part): bool => 'people' === $part ? $seesPeople : null !== $venue, \ARRAY_FILTER_USE_KEY));
        $day = $performance->getStartsOn() ?? $time->today();

        return $this->render('venue/sheet.html.twig', [
            ...$this->sheet($venue, $parts),
            'performance' => $performance,
            'has_times' => true === $crew?->isCalendarEnabled(),
            'people' => ($parts['people'] ?? false) ? $assignments->findAt([$performance])[$performance->getId()->toRfc4122()] ?? [] : [],
            'last_time' => null === $venue ? null : $performances->findLastTroubleAt($venue, $this->currentUser(), $day),
        ]);
    }

    /**
     * @param array<string, bool> $parts
     *
     * @return array<string, mixed>
     */
    private function sheet(?Venue $venue, array $parts): array
    {
        $user = $this->currentUser();
        $wants = static fn (string $part): bool => $parts[$part] ?? false;
        if (null === $venue) {
            return ['venue' => null, 'parts' => $parts, 'contacts' => [], 'equipment' => EquipmentTree::of([]), 'patches' => [], 'photos' => []];
        }

        return [
            'venue' => $venue,
            'performance' => null,
            'parts' => $parts,
            'contacts' => $wants('contacts') ? $this->contacts->findAt($venue, $user) : [],
            'equipment' => EquipmentTree::of($wants('equipment') ? $this->equipment->findAtVenue($venue) : []),
            'patches' => array_map(
                fn (Patch $patch): array => ['patch' => $patch, 'content' => $this->patchManager->read($patch->getLatestRevision())],
                $wants('patches') ? $this->patches->findAtVenue($venue, $user) : [],
            ),
            'photos' => array_filter($wants('photos') ? $this->attachments->findAtVenue($venue, $user) : [], static fn (Attachment $attachment): bool => $attachment->isPhoto()),
        ];
    }

    /**
     * @param array<string, bool> $parts what there is to choose, and whether it is ticked to begin with
     *
     * @return array<string, bool>
     */
    private static function chosen(Request $request, array $parts): array
    {
        // A form with nothing ticked sends nothing, so it also says that it was sent.
        $chosen = $request->query->has('chosen') ? $request->query->all('parts') : null;
        foreach ($parts as $part => $default) {
            $parts[$part] = null === $chosen ? $default : \in_array($part, $chosen, true);
        }

        return $parts;
    }
}
