<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\CalendarWriter;
use App\Calendar\Roster;
use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Entity\Contact;
use App\Entity\Contract\Scoped;
use App\Entity\Crew;
use App\Entity\PatchRevision;
use App\Entity\Performance;
use App\Entity\Scope;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\Answer;
use App\Enum\CrewRole;
use App\Enum\PerformanceStatus;
use App\Form\PerformanceBatchType;
use App\Form\PerformanceType;
use App\Repository\AssignmentRepository;
use App\Repository\AttachmentRepository;
use App\Repository\ContactRepository;
use App\Repository\PatchRepository;
use App\Repository\PerformanceRepository;
use App\Repository\ShowRepository;
use App\Repository\VenueRepository;
use App\Security\Permission;
use App\Security\ScopePolicy;
use App\Service\ScopeGuard;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Which show played where. Entered from the show or from the venue, and shown on both. */
final class PerformanceController extends AppController
{
    /** To begin with. The page adds more as they fill up. */
    private const int EMPTY_ROWS = 5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VenueRepository $venues,
        private readonly AttachmentRepository $attachments,
        private readonly PatchRepository $patches,
        private readonly ScopePolicy $policy,
        private readonly AssignmentRepository $assignments,
        private readonly ClockInterface $clock,
        private readonly ScopeGuard $scopeGuard,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** From a venue, the first step is to say which show it was. */
    #[Route('/venues/{id:venue}/performances/new', name: 'app_performance_pick', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'venue', statusCode: 404)]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'venue')]
    public function pick(Venue $venue, ShowRepository $shows): Response
    {
        return $this->render('performance/pick.html.twig', ['venue' => $venue, 'shows' => $shows->findPlayableAt($venue, $this->currentUser())]);
    }

    #[Route('/shows/{id:show}/performances/new', name: 'app_performance_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    #[IsGranted(Permission::EDIT, subject: 'show')]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'show')]
    public function new(Request $request, Show $show, #[MapQueryParameter] ?string $venue = null): Response
    {
        $this->refuseOneOff($show);

        return $this->handleNew($request, new Performance($show), $venue);
    }

    /** What others do in the house, or anything else that happens once: entered like a performance, without a show to choose first. */
    #[Route('/events/new', name: 'app_event_new', methods: ['GET', 'POST'])]
    public function newEvent(Request $request, #[MapQueryParameter] ?string $venue = null): Response
    {
        // It is there for the calendar, so a crew that has one comes first.
        $crew = array_find($this->currentUser()->getCrews(CrewRole::Editor), static fn (Crew $crew): bool => $crew->isCalendarEnabled());
        $show = new Show($this->currentUser(), null === $crew ? $this->defaultScope(everyone: false) : new Scope($crew, false), oneOff: true);

        return $this->handleNew($request, new Performance($show), $venue);
    }

    /** A whole list of dates at once, with the people for each when whoever leads the crew enters it. */
    #[Route('/shows/{id:show}/performances/bulk', name: 'app_performance_bulk', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::VIEW, subject: 'show', statusCode: 404)]
    #[IsGranted(Permission::EDIT, subject: 'show')]
    #[IsGranted(Permission::CONTRIBUTE, subject: 'show')]
    public function bulk(Request $request, Show $show, Roster $roster): Response
    {
        $this->refuseOneOff($show);
        $crew = $show->getCrew();
        $hasCalendar = true === $crew?->isCalendarEnabled();
        $form = $this->createForm(PerformanceBatchType::class, ['rows' => array_map(static fn (): Performance => new Performance($show), range(1, self::EMPTY_ROWS))], [
            'show' => $show,
            'spaces' => $this->spacesFor(new Performance($show)),
            'times' => $hasCalendar,
            'people' => $hasCalendar && $this->isGranted(Permission::MANAGE, $crew) ? array_values($roster->of($crew)) : [],
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $rows = $form->get('rows');
            $first = null;
            foreach ($rows as $row) {
                /** @var Performance $performance */
                $performance = $row->getData();
                $status = $form->get('status')->getData();
                $performance->setStatus($status instanceof PerformanceStatus ? $status : PerformanceStatus::Confirmed);
                $this->entityManager->persist($performance);
                $first = null === $first || $performance->getStartsOn() < $first ? $performance->getStartsOn() : $first;
                /** @var list<User|Contact> $people */
                $people = $row->has('people') ? $row->get('people')->getData() : [];
                foreach ($people as $person) {
                    \assert(null !== $crew);
                    $assignment = new Assignment($performance, $crew, $person);
                    // Whoever puts themselves there has said yes. Everybody else is asked.
                    if ($person === $this->currentUser()) {
                        $assignment->answerWith(Answer::Accepted, $this->currentUser(), $this->clock->now());
                    }
                    $this->entityManager->persist($assignment);
                }
            }
            $this->entityManager->flush();
            $this->addFlash('success', $this->translator->trans('performance.added_many', ['count' => \count($rows)]));

            return $hasCalendar
                ? $this->redirectToRoute('app_calendar', ['month' => $first?->format('Y-m')], Response::HTTP_SEE_OTHER)
                : $this->redirectToRoute('app_show_show', ['id' => $show->getId(), '_fragment' => 'performances'], Response::HTTP_SEE_OTHER);
        }

        return $this->render('performance/bulk.html.twig', ['form' => $form, 'show' => $show]);
    }

    #[Route('/performances/{id:performance}', name: 'app_performance_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    public function show(Performance $performance, PerformanceRepository $performances, ContactRepository $contacts, SiteTime $time): Response
    {
        $show = $performance->getShow();
        $day = $performance->getStartsOn() ?? $time->today();
        $venue = $performance->getVenue();
        $crew = $show->getCrew();
        $canAssign = true === $crew?->isCalendarEnabled() && $this->isGranted(Permission::MANAGE, $crew);
        $isOwnCalendar = $canAssign || (null !== $crew && \in_array($crew, $this->currentUser()->getCalendarCrews(), true));

        return $this->render('performance/show.html.twig', [
            'performance' => $performance,
            // What happens only once has no page of a show, so here is everything.
            'attachments' => $show->isOneOff() ? $this->attachments->findOfShow($show, [$performance], $this->currentUser()) : $this->attachments->findOfPerformance($performance, $this->currentUser()),
            'contacts' => $show->isOneOff() ? $contacts->findAt($show, $this->currentUser()) : [],
            // Who works is for the crew alone, also when everyone sees the show.
            'has_people' => $isOwnCalendar,
            'people' => $people = $isOwnCalendar ? $this->assignments->findAt([$performance])[$performance->getId()->toRfc4122()] ?? [] : [],
            // What this person was asked, if they were.
            'own' => array_find($people, fn (Assignment $assignment): bool => $assignment->isFor($this->currentUser())),
            'can_assign' => $canAssign,
            // For whoever is still to go there. Afterwards it has its own "what went wrong".
            'last_time' => null !== $venue && ($performance->getEndsOn() ?? $day) >= $time->today() ? $performances->findLastTroubleAt($venue, $this->currentUser(), $day) : null,
        ]);
    }

    /** For the calendar on somebody's phone, without giving it the whole feed. */
    #[Route('/performances/{id:performance}/date.ics', name: 'app_performance_ics', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(Permission::VIEW, subject: 'performance', statusCode: 404)]
    public function calendarFile(Performance $performance, CalendarWriter $writer, SluggerInterface $slugger): Response
    {
        $crew = $performance->getShow()->getCrew();
        $name = $slugger->slug($performance->getShow()->getTitle().' '.$performance->getStartsOn()?->format('Y-m-d'))->lower()->toString();

        return new Response($writer->writeOne($performance, $this->currentUser(), true === $crew?->isCalendarEnabled() && \in_array($crew, $this->currentUser()->getCalendarCrews(), true)), headers: [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, ($name ?: 'cug').'.ics'),
        ]);
    }

    #[Route('/performances/{id:performance}/edit', name: 'app_performance_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(Permission::EDIT, subject: 'performance')]
    public function edit(Request $request, Performance $performance): Response
    {
        return $this->handle($request, $performance, $this->spacesFor($performance), false);
    }

    private function handleNew(Request $request, Performance $performance, ?string $venue): Response
    {
        $spaces = $this->spacesFor($performance);
        $performance->setSpace(array_find($spaces, static fn (Space $space): bool => $space->getVenue()->getId()->toRfc4122() === $venue));

        return $this->handle($request, $performance, $spaces, true, null !== $venue && null === $performance->getSpace());
    }

    /** It has its one date. */
    private function refuseOneOff(Show $show): void
    {
        if ($show->isOneOff()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * @param list<Space> $spaces
     * @param bool        $venueHidden the venue asked for is not among them
     */
    private function handle(Request $request, Performance $performance, array $spaces, bool $new, bool $venueHidden = false): Response
    {
        $days = [$performance->getStartsOn(), $performance->getEndsOn()];
        $show = $performance->getShow();
        $scope = $show->getScope();
        $form = $this->createForm(PerformanceType::class, $performance, [
            'spaces' => $spaces,
            'patches' => $this->patchesFor($performance, $spaces),
            // Who keeps an event is chosen in the same form.
            'times' => true === $show->getCrew()?->isCalendarEnabled() || ($show->isOneOff() && [] !== $this->currentUser()->getCalendarCrews()),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $show->isOneOff()) {
            $this->checkKeeper($form, $performance, $scope);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($show);
            $this->entityManager->persist($performance);
            // App\EventListener\TellWorkersListener asks them, here it is only said.
            $askedAgain = !$new && $days != [$performance->getStartsOn(), $performance->getEndsOn()] && $this->hasOthersOn($performance);
            $this->entityManager->flush();
            $this->addFlash('success', $askedAgain ? 'answer.asked_again' : 'flash.saved');

            // A tour is entered faster when the empty form comes straight back.
            return match (true) {
                !$new || !$request->request->has('save_and_add') => $this->redirectToRoute('app_performance_show', ['id' => $performance->getId()], Response::HTTP_SEE_OTHER),
                // The next one is mostly in the same house.
                $show->isOneOff() => $this->redirectToRoute('app_event_new', ['venue' => $performance->getVenue()?->getId()], Response::HTTP_SEE_OTHER),
                default => $this->redirectToRoute('app_performance_new', ['id' => $show->getId()], Response::HTTP_SEE_OTHER),
            };
        }

        return $this->render('performance/form.html.twig', ['form' => $form, 'performance' => $performance, 'is_new' => $new, 'venue_hidden' => $venueHidden]);
    }

    /**
     * Whoever keeps an event has to see where it is, and nobody may lose what they keep at it.
     *
     * @param FormInterface<Performance> $form
     * @param Scope                      $before what it was until now
     */
    private function checkKeeper(FormInterface $form, Performance $performance, Scope $before): void
    {
        $show = $performance->getShow();
        $venue = $performance->getVenue();
        if (!$this->scopeGuard->allows($show, $before)) {
            $form->get('scope')->addError(new FormError($this->translator->trans('event.others_have_records', domain: 'validators')));
        }
        if (null !== $venue && !$this->policy->keeperSees($show, $venue->getScope(), $venue->getOwner())) {
            $form->get('scope')->addError(new FormError($this->translator->trans('event.keeper_misses_venue', domain: 'validators')));
        }
    }

    /** Whether anybody but the person at the keyboard works on it. */
    private function hasOthersOn(Performance $performance): bool
    {
        return array_any(
            $this->assignments->findAt([$performance])[$performance->getId()->toRfc4122()] ?? [],
            fn (Assignment $assignment): bool => !$assignment->isFor($this->currentUser()),
        );
    }

    /**
     * Only venues that everybody sees who keeps the show or a file of this performance. Elsewhere they
     * would lose sight of it. Who keeps an event is only known once the form is sent, see checkKeeper().
     *
     * @return list<Space>
     */
    private function spacesFor(Performance $performance): array
    {
        /** @var list<Scoped> $records */
        $records = [...($performance->getShow()->isOneOff() ? [] : [$performance->getShow()]), ...$this->attachments->findAllUnder($performance)];
        $spaces = [];
        foreach ($this->venues->findAllVisibleTo($this->currentUser()) as $venue) {
            if (array_all($records, fn (Scoped $record): bool => $this->policy->keeperSees($record, $venue->getScope(), $venue->getOwner()))) {
                array_push($spaces, ...$venue->getActiveSpaces());
            }
        }

        // The one it has stays possible, also after it was archived.
        $current = $performance->getSpace();

        return null === $current || \in_array($current, $spaces, true) ? $spaces : [$current, ...$spaces];
    }

    /**
     * Nothing to choose from when the patch it has is one this user can't see: then it stays as it is.
     *
     * @param list<Space> $spaces
     *
     * @return list<PatchRevision>
     */
    private function patchesFor(Performance $performance, array $spaces): array
    {
        $current = $performance->getPatchRevision();
        if (null !== $current && !$this->isGranted(Permission::VIEW, $current->getPatch())) {
            return [];
        }
        $revisions = [];
        foreach ($this->patches->findInSpaces($spaces, $this->currentUser()) as $patch) {
            array_push($revisions, ...$patch->getRevisions());
        }

        return null === $current || \in_array($current, $revisions, true) ? $revisions : [$current, ...$revisions];
    }
}
