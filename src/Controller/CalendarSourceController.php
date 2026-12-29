<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Crew;
use App\Entity\ExternalCalendar;
use App\Entity\Show;
use App\Enum\CalendarKind;
use App\Form\ExternalCalendarType;
use App\Incoming\CalendarAddress;
use App\Incoming\CalendarFetcher;
use App\Incoming\CalendarReader;
use App\Incoming\CalendarSync;
use App\Incoming\CalendarUnreadable;
use App\Repository\ExternalCalendarRepository;
use App\Repository\ShowRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The calendars that others share with a crew, for whoever leads it. */
final class CalendarSourceController extends AppController
{
    public function __construct(
        private readonly ExternalCalendarRepository $calendars,
        private readonly ShowRepository $shows,
        private readonly CalendarAddress $address,
        private readonly CalendarFetcher $fetcher,
        private readonly CalendarReader $reader,
        private readonly CalendarSync $sync,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        #[Target('calendar_source.limiter')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    #[Route('/calendar/sources', name: 'app_calendar_sources', methods: ['GET'])]
    public function index(): Response
    {
        $crews = $this->ledCrews();

        return $this->render('incoming/sources.html.twig', ['calendars' => $this->calendars->findOfCrews($crews), 'crews' => $crews]);
    }

    #[Route('/calendar/sources/new/{id}', name: 'app_calendar_source_new', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function new(Request $request, string $id): Response
    {
        $crew = array_find($this->ledCrews(), static fn (Crew $crew): bool => $crew->getId()->toRfc4122() === $id) ?? throw $this->createNotFoundException();
        $calendar = new ExternalCalendar($crew, $this->clock->now());
        $form = $this->form($calendar, true)->handleRequest($request);
        // A name isn't asked for: the calendar has one.
        if ($form->isSubmitted() && $form->isValid() && $this->takeAddress($form, $calendar)) {
            $this->entityManager->persist($calendar);
            $this->entityManager->flush();
            $this->sync->read($calendar);
            $this->addFlash('success', 'source.added');

            return $this->redirectToRoute('app_calendar_incoming', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('incoming/source_form.html.twig', ['form' => $form, 'calendar' => null, 'crew' => $crew, 'has_several_crews' => \count($this->ledCrews()) > 1]);
    }

    #[Route('/calendar/sources/{id:calendar}/edit', name: 'app_calendar_source_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(Request $request, ExternalCalendar $calendar): Response
    {
        $this->denyUnlessLed($calendar);
        $form = $this->form($calendar, false)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid() && $this->takeAddress($form, $calendar)) {
            $this->entityManager->flush();
            $this->addFlash('success', 'flash.saved');

            return $this->redirectToRoute('app_calendar_sources', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('incoming/source_form.html.twig', ['form' => $form, 'calendar' => $calendar, 'crew' => $calendar->getCrew(), 'has_several_crews' => \count($this->ledCrews()) > 1]);
    }

    /** Now, and not when it is due. */
    #[Route('/calendar/sources/{id:calendar}/read', name: 'app_calendar_source_read', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function read(ExternalCalendar $calendar): Response
    {
        $this->denyUnlessLed($calendar);
        $this->limit();
        $problem = $this->sync->read($calendar);
        $this->addFlash(null === $problem ? 'success' : 'error', null === $problem ? 'source.read_now' : 'source.problem_'.$problem->value);

        return $this->redirectToRoute('app_calendar_sources', status: Response::HTTP_SEE_OTHER);
    }

    /** What was confirmed from it stays in the crew's calendar. */
    #[Route('/calendar/sources/{id:calendar}/remove', name: 'app_calendar_source_remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function remove(ExternalCalendar $calendar): Response
    {
        $this->denyUnlessLed($calendar);
        $this->entityManager->remove($calendar);
        $this->entityManager->flush();
        $this->addFlash('success', 'source.removed');

        return $this->redirectToRoute('app_calendar_sources', status: Response::HTTP_SEE_OTHER);
    }

    /** @return FormInterface<ExternalCalendar> */
    private function form(ExternalCalendar $calendar, bool $isNew): FormInterface
    {
        /** @var list<Show> $shows */
        $shows = $this->shows->findOfCrew($calendar->getCrew());
        $show = $calendar->getShow();
        if (null !== $show && !\in_array($show, $shows, true)) {
            array_unshift($shows, $show);
        }

        return $this->createForm(ExternalCalendarType::class, $calendar, ['is_new' => $isNew, 'shows' => $shows]);
    }

    /**
     * Reads the calendar once before it is saved. Most addresses that people paste are the wrong one of
     * several, and now is when they still have the other window open.
     *
     * @param FormInterface<ExternalCalendar> $form
     */
    private function takeAddress(FormInterface $form, ExternalCalendar $calendar): bool
    {
        if (CalendarKind::Crew === $calendar->getKind()) {
            $calendar->setShow(null);
        }
        $typed = $form->get('address')->getData();
        if (!\is_string($typed) || '' === trim($typed)) {
            return true;
        }
        $this->limit();
        try {
            $address = $this->address->read($typed);
            $found = $this->reader->read((string) $this->fetcher->fetch($address)->contents);
        } catch (CalendarUnreadable $unreadable) {
            $form->get('address')->addError(new FormError($this->translator->trans('source.problem_'.$unreadable->problem->value)));

            return false;
        }
        $same = $this->calendars->findOneBy(['crew' => $calendar->getCrew(), 'addressHash' => $this->address->hash($address)]);
        if (null !== $same && $same !== $calendar) {
            $form->get('address')->addError(new FormError($this->translator->trans('source.twice', ['name' => $same->getName()])));

            return false;
        }
        $this->address->put($calendar, $address, $this->clock->now());
        if ('' === $calendar->getName()) {
            $calendar->setName($calendar->getShow()?->getTitle() ?? $found['name'] ?? $calendar->getHost());
        }

        return true;
    }

    private function limit(): void
    {
        if (!$this->limiter->create($this->currentUser()->getUserIdentifier())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }
    }

    /** @return non-empty-list<Crew> */
    private function ledCrews(): array
    {
        return $this->currentUser()->getLedCalendarCrews() ?: throw $this->createNotFoundException();
    }

    private function denyUnlessLed(ExternalCalendar $calendar): void
    {
        if (!\in_array($calendar->getCrew(), $this->ledCrews(), true)) {
            throw $this->createNotFoundException();
        }
    }
}
