<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\SiteTime;
use App\Entity\Crew;
use App\Entity\IncomingEvent;
use App\Entity\Space;
use App\Entity\Venue;
use App\Enum\EventState;
use App\Form\EventReviewType;
use App\Incoming\EventDecisions;
use App\Incoming\EventMatcher;
use App\Incoming\EventReview;
use App\Incoming\Proposal;
use App\Repository\ExternalCalendarRepository;
use App\Repository\IncomingEventRepository;
use App\Repository\ShowRepository;
use App\Repository\VenueRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What came in from shared calendars and waits for a decision. Only for whoever leads the crew: not
 * for its other members, and not for administrators of the site, whose view shows no crew's calendar either.
 */
final class IncomingController extends AppController
{
    public function __construct(
        private readonly IncomingEventRepository $events,
        private readonly EventMatcher $matcher,
        private readonly EventDecisions $decisions,
        private readonly SiteTime $time,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/calendar/incoming', name: 'app_calendar_incoming', methods: ['GET'])]
    public function index(ExternalCalendarRepository $calendars): Response
    {
        $crews = $this->ledCrews();
        $waiting = $this->events->findWaiting($crews, $this->time->today());
        $proposals = $this->matcher->match($waiting);
        $rows = [];
        $clear = [];
        foreach ($waiting as $event) {
            $proposal = $proposals[$event->getId()->toRfc4122()];
            $row = $this->row($event, $proposal);
            $row['alike'] = EventState::New === $event->getState() ? \count(EventDecisions::alike($event, $waiting)) : 0;
            $rows[] = $row;
            if ($row['ready'] && $proposal->isClear() && EventState::New === $event->getState()) {
                $clear[$event->getId()->toRfc4122()] = $row['seen'];
            }
        }

        return $this->render('incoming/index.html.twig', [
            'rows' => $rows,
            'clear' => $clear,
            'rejected' => $this->events->findRejected($crews, $this->time->today()),
            'calendars' => $calendars->findOfCrews($crews),
            'crews' => $crews,
        ]);
    }

    /** To change something before confirming it. */
    #[Route('/calendar/incoming/{id:event}', name: 'app_calendar_incoming_review', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function review(Request $request, IncomingEvent $event, ShowRepository $shows, VenueRepository $venues): Response
    {
        $crew = $this->crewOf($event);
        if (!$event->getState()->isWaiting() || EventState::Gone === $event->getState()) {
            return $this->backToQueue('incoming.decided_already', 'error');
        }
        $proposal = $this->matcher->match([$event])[$event->getId()->toRfc4122()];
        $review = EventReview::of($event, $proposal);
        $spaces = array_merge(...array_map(static fn (Venue $venue): array => $venue->getActiveSpaces(), $venues->findAllVisibleToCrew($crew)));
        // Those in the same town first.
        usort($spaces, static fn (Space $a, Space $b): int => \in_array($b, $proposal->nearby, true) <=> \in_array($a, $proposal->nearby, true));
        if (null !== $review->space && !\in_array($review->space, $spaces, true)) {
            // The one it has stays possible, also after it was archived.
            array_unshift($spaces, $review->space);
        }
        $known = $shows->findOfCrew($crew);
        // An event that somebody has entered already isn't among the shows, but this one is about it.
        $isKnownEvent = true === $review->show?->isOneOff();
        $form = $this->createForm(EventReviewType::class, $review, [
            'shows' => $isKnownEvent ? [$review->show, ...$known] : $known,
            'spaces' => $spaces,
            'choose_show' => null === $event->getPerformance(),
            'one_off' => null === $event->getPerformance() && !$isKnownEvent && !$event->getCalendar()->isOfOneShow(),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            return $this->decisions->confirm($event, $request->request->getString('seen'), $this->currentUser(), $review)
                ? $this->backToQueue('incoming.confirmed')
                : $this->backToQueue('incoming.moved_on', 'error');
        }

        return $this->render('incoming/review.html.twig', ['form' => $form, ...$this->row($event, $proposal)]);
    }

    /** As it is on the page. The page of a town with several venues also says which one was chosen. */
    #[Route('/calendar/incoming/{id:event}/confirm', name: 'app_calendar_incoming_confirm', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function confirm(Request $request, IncomingEvent $event): Response
    {
        $this->crewOf($event);
        $space = $request->request->get('space');
        if ('' === $space) {
            // The browser insists on a choice.
            throw new BadRequestHttpException();
        }
        $review = \is_string($space) && 'new' !== $space ? $this->withChosenSpace($event, $space) : null;

        return $this->decisions->confirm($event, $request->request->getString('seen'), $this->currentUser(), $review)
            ? $this->backToQueue('incoming.confirmed')
            : $this->backToQueue('incoming.moved_on', 'error');
    }

    /** All that leave no question open, as they were on the page. */
    #[Route('/calendar/incoming/confirm', name: 'app_calendar_incoming_confirm_clear', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function confirmClear(Request $request): Response
    {
        $crews = $this->ledCrews();
        $seen = $request->request->all('events');
        $confirmed = 0;
        foreach ($this->events->findWaiting($crews, $this->time->today()) as $event) {
            $one = $seen[$event->getId()->toRfc4122()] ?? null;
            if (\is_string($one) && EventState::New === $event->getState()) {
                $confirmed += $this->decisions->confirm($event, $one, $this->currentUser()) ? 1 : 0;
            }
        }
        $this->addFlash($confirmed > 0 ? 'success' : 'error', $this->translator->trans('incoming.confirmed_many', ['count' => $confirmed]));

        return $this->redirectToRoute('app_calendar_incoming', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/calendar/incoming/{id:event}/reject', name: 'app_calendar_incoming_reject', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function reject(Request $request, IncomingEvent $event): Response
    {
        $this->crewOf($event);
        $isNew = EventState::New === $event->getState();
        if ($isNew && $request->request->getBoolean('alike')) {
            $this->addFlash('success', $this->translator->trans('incoming.rejected_many', ['count' => $this->decisions->rejectAlike($event, $this->currentUser())]));

            return $this->redirectToRoute('app_calendar_incoming', status: Response::HTTP_SEE_OTHER);
        }

        return $this->decisions->reject($event, $request->request->getString('seen'), $this->currentUser())
            ? $this->backToQueue($isNew ? 'incoming.rejected' : 'incoming.kept')
            : $this->backToQueue('incoming.moved_on', 'error');
    }

    /** The performance goes too, because it isn't in the shared calendar any more. */
    #[Route('/calendar/incoming/{id:event}/archive', name: 'app_calendar_incoming_archive', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function archive(Request $request, IncomingEvent $event): Response
    {
        $this->crewOf($event);

        return $this->decisions->archive($event, $request->request->getString('seen'), $this->currentUser())
            ? $this->backToQueue('flash.archived')
            : $this->backToQueue('incoming.moved_on', 'error');
    }

    /** Somebody rejected it by mistake. */
    #[Route('/calendar/incoming/{id:event}/restore', name: 'app_calendar_incoming_restore', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function restore(IncomingEvent $event): Response
    {
        $this->crewOf($event);
        $this->decisions->restore($event);

        return $this->backToQueue('incoming.restored');
    }

    /** @return array{event: IncomingEvent, proposal: Proposal, review: EventReview, seen: string, ready: bool, alike: int} */
    private function row(IncomingEvent $event, Proposal $proposal): array
    {
        return [
            'event' => $event,
            'proposal' => $proposal,
            'review' => EventReview::of($event, $proposal),
            'seen' => $this->decisions->seen($event, $proposal),
            'ready' => $this->decisions->isReady($event, $proposal),
            'alike' => 0,
        ];
    }

    /** One of those that the page offered. */
    private function withChosenSpace(IncomingEvent $event, string $id): EventReview
    {
        $proposal = $this->matcher->match([$event])[$event->getId()->toRfc4122()];
        $review = EventReview::of($event, $proposal);
        $review->space = array_find($proposal->nearby, static fn (Space $space): bool => $space->getId()->toRfc4122() === $id) ?? throw new BadRequestHttpException();

        return $review;
    }

    /** @return non-empty-list<Crew> */
    private function ledCrews(): array
    {
        return $this->currentUser()->getLedCalendarCrews() ?: throw $this->createNotFoundException();
    }

    private function crewOf(IncomingEvent $event): Crew
    {
        $crew = $event->getCalendar()->getCrew();

        return \in_array($crew, $this->ledCrews(), true) ? $crew : throw $this->createNotFoundException();
    }

    private function backToQueue(string $message, string $type = 'success'): Response
    {
        $this->addFlash($type, $message);

        return $this->redirectToRoute('app_calendar_incoming', status: Response::HTTP_SEE_OTHER);
    }
}
