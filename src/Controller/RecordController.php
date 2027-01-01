<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\Contract\Archivable;
use App\Entity\EquipmentItem;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\SeatingPlan;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Repository\AttachmentRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Security\Permission;
use App\Service\PermanentDeleter;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Archiving, bringing back and permanent deletion, which work the same for every kind of record. */
#[Route('/records/{type}/{id}', requirements: ['type' => 'venue|space|equipment|contact|file|patch|seating|show|performance', 'id' => Requirement::UUID])]
final class RecordController extends AppController
{
    private const TYPES = [
        'venue' => Venue::class,
        'space' => Space::class,
        'equipment' => EquipmentItem::class,
        'contact' => Contact::class,
        'file' => Attachment::class,
        'patch' => Patch::class,
        'seating' => SeatingPlan::class,
        'show' => Show::class,
        'performance' => Performance::class,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly RecordPresenter $presenter,
    ) {
    }

    #[Route('/archive', name: 'app_record_archive', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function archive(string $type, string $id): Response
    {
        $record = $this->find($type, $id);
        $this->denyAccessUnlessGranted(Permission::EDIT, $record);
        if (!$record instanceof Archivable) {
            throw $this->createNotFoundException();
        }
        if ($this->isLastSpace($record)) {
            $this->addFlash('error', 'space.last_one');

            return $this->backTo($record);
        }

        $record->archive($this->clock->now());
        $this->entityManager->flush();
        $this->addFlash('success', 'flash.archived');

        return $this->backTo($record);
    }

    #[Route('/restore', name: 'app_record_restore', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function restore(string $type, string $id): Response
    {
        $record = $this->find($type, $id);
        $this->denyAccessUnlessGranted(Permission::EDIT, $record);
        if (!$record instanceof Archivable) {
            throw $this->createNotFoundException();
        }

        $record->restore();
        $this->entityManager->flush();
        $this->addFlash('success', 'flash.restored');

        return $this->backTo($record);
    }

    #[Route('/delete', name: 'app_record_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, string $type, string $id, PermanentDeleter $deleter, AttachmentRepository $attachments, PatchRepository $patches, PerformanceRepository $performances): Response
    {
        $record = $this->find($type, $id);
        $this->denyAccessUnlessGranted(Permission::DELETE, $record);
        if ($this->isLastSpace($record)) {
            $this->addFlash('error', 'space.last_one');

            return $this->backTo($record);
        }

        $name = $this->presenter->name($record);
        // A venue or show takes other crews' files with it, so its name has to be typed.
        $typeName = $record instanceof Venue || $record instanceof Show;
        $mismatch = false;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $mismatch = $typeName && trim($request->request->getString('confirm')) !== $name;
            if (!$mismatch) {
                $target = $this->afterDeleting($record);
                $deleter->delete($record);
                $this->addFlash('success', 'flash.deleted');

                return $target;
            }
        }

        return $this->render('record/delete.html.twig', [
            'record' => $record,
            'type' => $type,
            'name' => $name,
            'type_name' => $typeName,
            'mismatch' => $mismatch,
            'file_count' => $typeName ? \count($attachments->findAllUnder($record)) : 0,
            'patch_count' => $record instanceof Venue || $record instanceof Space ? \count($patches->findAllUnder($record)) : 0,
            'performance_count' => match (true) {
                $record instanceof Venue, $record instanceof Space => \count($performances->findAllAt($record)),
                $record instanceof Show => $performances->count(['show' => $record]),
                default => 0,
            },
            'back' => $this->presenter->url($record),
        ], new Response(status: $mismatch ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function find(string $type, string $id): Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance
    {
        $record = $this->entityManager->find(self::TYPES[$type], $id);
        if (null === $record || !$this->isGranted(Permission::VIEW, $record)) {
            throw $this->createNotFoundException();
        }

        return $record;
    }

    private function isLastSpace(object $record): bool
    {
        return $record instanceof Space && [$record] === $record->getVenue()->getActiveSpaces();
    }

    private function backTo(Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance $record): Response
    {
        return $this->redirect($this->presenter->url($record), Response::HTTP_SEE_OTHER);
    }

    private function afterDeleting(Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance $record): Response
    {
        return match (true) {
            $record instanceof Venue => $this->redirectToRoute('app_venue_index', status: Response::HTTP_SEE_OTHER),
            $record instanceof Contact => $this->redirectToRoute('app_contact_index', status: Response::HTTP_SEE_OTHER),
            $record instanceof Show => $this->redirectToRoute('app_show_index', status: Response::HTTP_SEE_OTHER),
            $record instanceof Attachment => $this->backTo($record->getTarget()),
            $record instanceof Performance => $this->afterDeletingDate($record),
            default => $this->backTo($record->getVenue()),
        };
    }

    /** Its show stays, unless it was the only thing in it. */
    private function afterDeletingDate(Performance $performance): Response
    {
        $venue = $performance->getVenue();

        return match (true) {
            !$performance->getShow()->isOneOff() => $this->backTo($performance->getShow()),
            [] !== $this->currentUser()->getCalendarCrews() => $this->redirectToRoute('app_calendar', ['month' => $performance->getStartsOn()?->format('Y-m')], Response::HTTP_SEE_OTHER),
            null !== $venue => $this->backTo($venue),
            default => $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER),
        };
    }
}
