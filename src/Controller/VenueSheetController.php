<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\Patch;
use App\Entity\Venue;
use App\Equipment\EquipmentTree;
use App\Patch\PatchManager;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\EquipmentItemRepository;
use App\Repository\PatchRepository;
use App\Security\Permission;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A venue on paper. Only what the person sees themselves, and no shows: a sheet gets passed around, and those
 * are a crew's own.
 */
final class VenueSheetController extends AppController
{
    /** What can be left out, and whether it is on the sheet to begin with. */
    private const array PARTS = ['contacts' => true, 'equipment' => true, 'patches' => false, 'photos' => false];

    #[Route('/venues/{id:venue}/sheet', name: 'app_venue_sheet', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function __invoke(
        Request $request,
        Venue $venue,
        ContactRepository $contacts,
        EquipmentItemRepository $equipment,
        PatchRepository $patches,
        PatchManager $patchManager,
        AttachmentRepository $attachments,
    ): Response {
        // A form with nothing ticked sends nothing, so it also says that it was sent.
        $chosen = $request->query->has('chosen') ? $request->query->all('parts') : null;
        $parts = self::PARTS;
        foreach ($parts as $part => $default) {
            $parts[$part] = null === $chosen ? $default : \in_array($part, $chosen, true);
        }
        $user = $this->currentUser();

        return $this->render('venue/sheet.html.twig', [
            'venue' => $venue,
            'parts' => $parts,
            'contacts' => $parts['contacts'] ? $contacts->findAt($venue, $user) : [],
            'equipment' => EquipmentTree::of($parts['equipment'] ? $equipment->findAtVenue($venue) : []),
            'patches' => array_map(
                static fn (Patch $patch): array => ['patch' => $patch, 'content' => $patchManager->read($patch->getLatestRevision())],
                $parts['patches'] ? $patches->findAtVenue($venue, $user) : [],
            ),
            'photos' => array_filter($parts['photos'] ? $attachments->findAtVenue($venue, $user) : [], static fn (Attachment $attachment): bool => $attachment->isPhoto()),
        ]);
    }
}
