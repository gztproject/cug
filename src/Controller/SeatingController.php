<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\SeatingPlan;
use App\Entity\Space;
use App\Form\SeatingPlanType;
use App\Repository\SeatingPlanRepository;
use App\Seating\PretixPlan;
use App\Seating\SeatTable;
use App\Seating\Section;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Where people sit in a space: typed as short lines, drawn, and exported for ticketing systems. */
final class SeatingController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/spaces/{id:space}/seating/new', name: 'app_seating_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'space')]
    public function new(Request $request, Space $space, SeatingPlanRepository $plans, TranslatorInterface $translator): Response
    {
        $plan = new SeatingPlan($space);
        $from = $request->query->getString('from');
        $model = Uuid::isValid($from) ? $plans->findOneBy(['id' => $from, 'space' => $space]) : null;
        if (null !== $model) {
            $plan->setName($translator->trans('seating.copy_of', ['name' => $model->getName()]))->setRemarks($model->getRemarks())->setSections($model->getSections());
        } else {
            $first = new Section();
            $first->name = $translator->trans('seating.first_section');
            $plan->setName($translator->trans('seating.first_name'))->setSections([$first]);
        }

        return $this->handle($request, $plan, true);
    }

    #[Route('/seating/{id:plan}', name: 'app_seating_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'plan', statusCode: 404)]
    public function show(SeatingPlan $plan): Response
    {
        return $this->render('seating/show.html.twig', ['plan' => $plan, 'layout' => $plan->getLayout()]);
    }

    #[Route('/seating/{id:plan}/edit', name: 'app_seating_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'plan')]
    public function edit(Request $request, SeatingPlan $plan): Response
    {
        return $this->handle($request, $plan, false);
    }

    /** Draws what is typed so far. Saves nothing. */
    #[Route('/spaces/{id:space}/seating/preview', name: 'app_seating_preview', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(Permission::EDIT, subject: 'space')]
    public function preview(Request $request, Space $space): Response
    {
        $plan = new SeatingPlan($space);
        $form = $this->createForm(SeatingPlanType::class, $plan)->handleRequest($request);
        if (!$form->isSubmitted()) {
            throw $this->createNotFoundException();
        }

        return $this->render('seating/_preview.html.twig', ['form' => $form, 'layout' => $form->get('sections')->isValid() ? $plan->getLayout() : null]);
    }

    #[Route('/seating/{id:plan}/export/{format}', name: 'app_seating_export', requirements: ['id' => Requirement::UUID, 'format' => 'pretix|csv'], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'plan', statusCode: 404)]
    public function export(SeatingPlan $plan, string $format, PretixPlan $pretix, SeatTable $table, SluggerInterface $slugger): Response
    {
        [$content, $type, $ending] = 'pretix' === $format
            ? [json_encode($pretix->of($plan), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), 'application/json', '.pretix.json']
            : [$table->write($plan), 'text/csv; charset=UTF-8', '.csv'];
        $name = $slugger->slug($plan->getVenue()->getName().' '.$plan->getName())->lower()->truncate(120)->toString();

        return new Response($content, headers: [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name.$ending),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function handle(Request $request, SeatingPlan $plan, bool $new): Response
    {
        $form = $this->createForm(SeatingPlanType::class, $plan)->handleRequest($request);
        $isValid = $form->isSubmitted() && $form->isValid();
        if ($isValid) {
            $this->entityManager->persist($plan);
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_seating_show', ['id' => $plan->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('seating/form.html.twig', ['form' => $form, 'plan' => $plan, 'is_new' => $new]);
    }
}
