<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\EquipmentItem;
use App\Entity\Venue;
use App\Enum\EquipmentKind;
use App\Form\EquipmentItemType;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class EquipmentController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/venues/{id:venue}/equipment/new', name: 'app_equipment_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function new(Request $request, Venue $venue, #[MapQueryParameter] ?EquipmentKind $kind = null): Response
    {
        return $this->handle($request, new EquipmentItem($venue)->setKind($kind), true);
    }

    #[Route('/equipment/{id:item}/edit', name: 'app_equipment_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'item')]
    public function edit(Request $request, EquipmentItem $item): Response
    {
        return $this->handle($request, $item, false);
    }

    #[Route('/equipment/{id:item}/checked', name: 'app_equipment_checked', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'item')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function checked(EquipmentItem $item, ClockInterface $clock): Response
    {
        $item->markChecked($clock->now(), $this->currentUser());
        $this->entityManager->flush();
        $this->addFlash('success', 'equipment.checked');

        return $this->redirectToRoute('app_equipment_edit', ['id' => $item->getId()], Response::HTTP_SEE_OTHER);
    }

    /** From the list of what has no category yet, without opening each one. */
    #[Route('/equipment/{id:item}/kind', name: 'app_equipment_sort', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'item')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function sort(Request $request, EquipmentItem $item): Response
    {
        $kind = EquipmentKind::tryFrom($request->request->getString('kind'));
        if (null !== $kind) {
            $item->setKind($kind);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');
        }

        // Back to the list, where the next one waits.
        return $this->redirectToRoute('app_venue_show', ['id' => $item->getVenue()->getId(), '_fragment' => 'equipment'], Response::HTTP_SEE_OTHER);
    }

    private function handle(Request $request, EquipmentItem $item, bool $new): Response
    {
        $form = $this->createForm(EquipmentItemType::class, $item)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($item);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            // Entering a list goes faster when the empty form comes straight back. The next one is often of the same kind.
            if ($new && $request->request->has('save_and_add')) {
                return $this->redirectToRoute('app_equipment_new', ['id' => $item->getVenue()->getId(), 'kind' => $item->getKind()?->value], Response::HTTP_SEE_OTHER);
            }

            return $this->redirectToRoute('app_venue_show', ['id' => $item->getVenue()->getId(), '_fragment' => 'equipment'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('equipment/form.html.twig', ['form' => $form, 'item' => $item, 'is_new' => $new]);
    }
}
