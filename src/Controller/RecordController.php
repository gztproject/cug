<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\Contract\Archivable;
use App\Entity\EquipmentItem;
use App\Entity\Space;
use App\Entity\Venue;
use App\Repository\AttachmentRepository;
use App\Security\Permission;
use App\Service\PermanentDeleter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Archiving, bringing back and permanent deletion, which work the same for every kind of record. */
#[Route('/records/{type}/{id}', requirements: ['type' => 'venue|space|equipment|contact|file', 'id' => Requirement::UUID])]
final class RecordController extends AppController
{
    private const TYPES = [
        'venue' => Venue::class,
        'space' => Space::class,
        'equipment' => EquipmentItem::class,
        'contact' => Contact::class,
        'file' => Attachment::class,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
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
    public function delete(Request $request, string $type, string $id, PermanentDeleter $deleter, AttachmentRepository $attachments): Response
    {
        $record = $this->find($type, $id);
        $this->denyAccessUnlessGranted(Permission::DELETE, $record);
        if ($this->isLastSpace($record)) {
            $this->addFlash('error', 'space.last_one');

            return $this->backTo($record);
        }

        $name = $this->nameOf($record);
        $mismatch = false;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            // A venue takes other crews' files with it, so its name has to be typed.
            $mismatch = $record instanceof Venue && trim($request->request->getString('confirm')) !== $name;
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
            'mismatch' => $mismatch,
            'file_count' => $record instanceof Venue ? \count($attachments->findAllAtVenue($record)) : null,
            'back' => $this->urlOf($record),
        ], new Response(status: $mismatch ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function find(string $type, string $id): Venue|Space|EquipmentItem|Contact|Attachment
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

    private function nameOf(Venue|Space|EquipmentItem|Contact|Attachment $record): string
    {
        return match (true) {
            $record instanceof EquipmentItem => $record->getFullName(),
            $record instanceof Attachment => $record->getTitle(),
            default => $record->getName(),
        };
    }

    private function urlOf(Venue|Space|EquipmentItem|Contact|Attachment $record): string
    {
        return match (true) {
            $record instanceof Venue => $this->generateUrl('app_venue_show', ['id' => $record->getId()]),
            $record instanceof Contact => $this->generateUrl('app_contact_show', ['id' => $record->getId()]),
            $record instanceof Attachment => $this->generateUrl('app_attachment_show', ['id' => $record->getId()]),
            default => $this->generateUrl('app_venue_show', ['id' => $record->getVenue()->getId()]),
        };
    }

    private function backTo(Venue|Space|EquipmentItem|Contact|Attachment $record): Response
    {
        return $this->redirect($this->urlOf($record), Response::HTTP_SEE_OTHER);
    }

    private function afterDeleting(Venue|Space|EquipmentItem|Contact|Attachment $record): Response
    {
        return match (true) {
            $record instanceof Venue => $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER),
            $record instanceof Contact => $this->redirectToRoute('app_contact_index', status: Response::HTTP_SEE_OTHER),
            $record instanceof Attachment => $this->backTo($record->getHomeVenue()),
            default => $this->backTo($record->getVenue()),
        };
    }
}
