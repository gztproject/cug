<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Venue;
use App\Enum\EquipmentCondition;
use App\Enum\EquipmentKind;
use App\Equipment\EquipmentImporter;
use App\Equipment\EquipmentPlan;
use App\Equipment\EquipmentTable;
use App\Exchange\InvalidExchangeFile;
use App\Form\EquipmentTableType;
use App\Repository\EquipmentItemRepository;
use App\Security\Permission;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** A venue's equipment in a spreadsheet: take it out, change it there, look at what is different, and bring it back. */
final class EquipmentTableController extends AppController
{
    public function __construct(
        private readonly EquipmentImporter $importer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/venues/{id:venue}/equipment.csv', name: 'app_equipment_export', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    public function export(Venue $venue, EquipmentItemRepository $equipment, EquipmentTable $table, SluggerInterface $slugger): Response
    {
        $name = $slugger->slug($venue->getName().' '.$this->translator->trans('equipment.title'))->lower()->truncate(100);

        return new Response($table->write($venue, $equipment->findAtVenue($venue)), headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name.'.csv'),
            'Cache-Control' => 'no-store',
        ]);
    }

    /** The preview comes straight after the upload. It carries the table along, so nothing is kept on the server. */
    #[Route('/venues/{id:venue}/equipment/import', name: 'app_equipment_import', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    public function upload(Request $request, Venue $venue): Response
    {
        $form = $this->createForm(EquipmentTableType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form->get('file')->getData();
            \assert($file instanceof UploadedFile);
            try {
                $content = $file->getContent();

                return $this->preview($venue, $content, $this->importer->plan($venue, $content));
            } catch (InvalidExchangeFile $problem) {
                $form->get('file')->addError(new FormError($this->translator->trans($problem->reason, $problem->parameters)));
            }
        }

        return $this->render('equipment/import.html.twig', [
            'form' => $form,
            'venue' => $venue,
            'kinds' => EquipmentKind::cases(),
            'conditions' => EquipmentCondition::cases(),
        ]);
    }

    #[Route('/venues/{id:venue}/equipment/import/save', name: 'app_equipment_import_save', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'venue')]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function save(Request $request, Venue $venue): Response
    {
        $content = (string) base64_decode($request->request->getString('table'), true);
        $keys = array_values(array_filter($request->request->all('keys'), is_string(...)));
        try {
            // The last field of the form. PHP drops what is over its limit without a word.
            $complete = $request->request->has('complete');
            if ($complete && $this->importer->import($venue, $content, $keys, $request->request->getString('seen'))) {
                $this->addFlash('success', $this->translator->trans('equipment.table_saved', ['count' => \count($keys)]));

                return $this->redirectToRoute('app_venue_show', ['id' => $venue->getId(), '_fragment' => 'equipment'], Response::HTTP_SEE_OTHER);
            }

            return $this->preview($venue, $content, $this->importer->plan($venue, $content), $keys, $complete ? 'equipment.table_changed_meanwhile' : 'import.incomplete');
        } catch (InvalidExchangeFile $problem) {
            $this->addFlash('error', $this->translator->trans($problem->reason, $problem->parameters));

            return $this->redirectToRoute('app_equipment_import', ['id' => $venue->getId()], Response::HTTP_SEE_OTHER);
        }
    }

    /** @param ?list<string> $keys what was ticked before, or null for everything */
    private function preview(Venue $venue, string $content, EquipmentPlan $plan, ?array $keys = null, ?string $error = null): Response
    {
        return $this->render('equipment/import_preview.html.twig', [
            'venue' => $venue,
            'plan' => $plan,
            'table' => base64_encode($content),
            'keys' => $keys,
            'error' => $error,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
