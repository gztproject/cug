<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Entity\Show;
use App\Form\ShowType;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\PerformanceRepository;
use App\Repository\ShowRepository;
use App\Security\Permission;
use App\Service\ScopeGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ShowController extends AppController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/shows', name: 'app_show_index', methods: ['GET'])]
    public function index(ShowRepository $shows, PerformanceRepository $performances, SiteTime $time, #[MapQueryParameter] int $page = 1, #[MapQueryParameter] bool $archived = false): Response
    {
        $page = max(1, min($page, 10000));
        $found = $shows->findPage($this->currentUser(), $archived, $page);

        return $this->render('show/index.html.twig', [
            'shows' => $shown = \array_slice($found, 0, ShowRepository::PAGE_SIZE),
            'next' => $archived ? [] : $performances->findNextOf($shown, $this->currentUser(), $time->today()),
            'page' => $page,
            'has_next' => \count($found) > ShowRepository::PAGE_SIZE,
            'archived' => $archived,
        ]);
    }

    /** With a venue in the address, the next step is the performance there. From the calendar it is one anywhere. */
    #[Route('/shows/new', name: 'app_show_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[MapQueryParameter] ?string $venue = null, #[MapQueryParameter] bool $calendar = false): Response
    {
        $show = new Show($this->currentUser(), $this->defaultScope(everyone: false));
        $form = $this->createForm(ShowType::class, $show)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($show);
            $this->entityManager->flush();
            $this->addFlash('success', null === $venue && !$calendar ? 'show.created' : 'show.created_for_venue');

            return null === $venue && !$calendar
                ? $this->redirectToRoute('app_show_show', ['id' => $show->getId()], Response::HTTP_SEE_OTHER)
                : $this->redirectToRoute('app_performance_new', ['id' => $show->getId(), 'venue' => $venue], Response::HTTP_SEE_OTHER);
        }

        return $this->render('show/form.html.twig', ['form' => $form, 'show' => null]);
    }

    #[Route('/shows/{id:show}', name: 'app_show_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    public function show(Show $show, PerformanceRepository $performances, ContactRepository $contacts, AttachmentRepository $attachments, SiteTime $time): Response
    {
        if ($show->isOneOff()) {
            return $this->toItsOnlyDate($show, $performances, 'app_performance_show');
        }
        $visible = $performances->findOfShow($show, $this->currentUser());

        return $this->render('show/show.html.twig', [
            'show' => $show,
            'performances' => $time->split($visible),
            'contacts' => $contacts->findAt($show, $this->currentUser()),
            'attachments' => $attachments->findOfShow($show, $visible, $this->currentUser()),
        ]);
    }

    #[Route('/shows/{id:show}/edit', name: 'app_show_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'show')]
    public function edit(Request $request, Show $show, ScopeGuard $scopeGuard, TranslatorInterface $translator, PerformanceRepository $performances): Response
    {
        if ($show->isOneOff()) {
            return $this->toItsOnlyDate($show, $performances, 'app_performance_edit');
        }
        $scope = $show->getScope();
        $form = $this->createForm(ShowType::class, $show)->handleRequest($request);
        if ($form->isSubmitted() && !$scopeGuard->allows($show, $scope)) {
            $form->get('scope')->addError(new FormError($translator->trans('show.others_have_records', domain: 'validators')));
        }
        if ($form->isSubmitted() && $show->getCrew() !== $scope->crew && !$scopeGuard->seesItsVenues($show)) {
            $form->get('scope')->addError(new FormError($translator->trans('show.keeper_misses_venues', domain: 'validators')));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_show_show', ['id' => $show->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('show/form.html.twig', ['form' => $form, 'show' => $show]);
    }

    #[Route('/shows/{id:show}/archived', name: 'app_show_archived', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::EDIT, subject: 'show')]
    public function archived(Show $show, PerformanceRepository $performances, AttachmentRepository $attachments): Response
    {
        $user = $this->currentUser();

        return $this->render('record/archived.html.twig', [
            'record' => $show,
            'groups' => [
                ['title' => 'performance.plural', 'type' => 'performance', 'items' => $performances->findOfShow($show, $user, archived: true)],
                ['title' => 'attachment.files_title', 'type' => 'file', 'items' => $attachments->findOfShow($show, $performances->findOfShow($show, $user, archived: null), $user, archived: true)],
            ],
        ]);
    }

    /** What happens only once is seen and changed there. Links to the show itself come from the search and from contacts. */
    private function toItsOnlyDate(Show $show, PerformanceRepository $performances, string $route): Response
    {
        $performance = $performances->findOfShow($show, $this->currentUser(), archived: null)[0] ?? throw $this->createNotFoundException();

        return $this->redirectToRoute($route, ['id' => $performance->getId()]);
    }
}
