<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Calendar\CalendarWriter;
use App\Calendar\Month;
use App\Calendar\Roster;
use App\Calendar\SiteTime;
use App\Entity\CalendarLink;
use App\Entity\Crew;
use App\Repository\AssignmentRepository;
use App\Repository\CalendarLinkRepository;
use App\Repository\IncomingEventRepository;
use App\Repository\PerformanceRepository;
use App\Repository\ShowRepository;
use App\Security\Permission;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Translation\LocaleSwitcher;

/** For members of crews that have turned the calendar on. For everybody else it doesn't exist. */
final class CalendarController extends AppController
{
    /** A new address waits here for the page after the redirect, and is shown once. */
    private const string NEW_LINK = 'calendar_link';
    /** How much of what follows the month is listed below it. */
    private const int LATER = 5;
    private const string LATER_WITHIN = '+6 months';

    #[Route('/calendar', name: 'app_calendar', methods: ['GET'])]
    public function month(
        PerformanceRepository $performances,
        AssignmentRepository $assignments,
        Roster $roster,
        IncomingEventRepository $incoming,
        SiteTime $time,
        #[MapQueryParameter] string $month = '',
        #[MapQueryParameter] string $crew = '',
        #[MapQueryParameter] bool $mine = false,
    ): Response {
        $crews = $this->calendarCrews();
        $chosen = $this->chooseCrew($crew);
        $today = $time->today();
        $page = Month::read($month, $today);
        $found = $performances->findInCalendar($this->currentUser(), null === $chosen ? $crews : [$chosen], $today, $page->from, $page->to, $mine);
        $assignable = [];
        foreach ($crews as $one) {
            if ($this->isGranted(Permission::MANAGE, $one)) {
                $assignable[$one->getId()->toRfc4122()] = $roster->names($one);
            }
        }

        // On a phone the month is a list of its dates, and after the last one it would simply end.
        $after = max($page->to->modify('+1 day'), $today);
        $later = $page->to < $today ? [] : \array_slice($performances->findInCalendar($this->currentUser(), null === $chosen ? $crews : [$chosen], $today, $after, $after->modify(self::LATER_WITHIN), $mine), 0, self::LATER);

        return $this->render('calendar/month.html.twig', [
            'month' => $page,
            'days' => $page->fill($found, $today),
            'is_empty' => [] === $found,
            'later' => $later,
            'assignments' => $assignments->findAt($found),
            // Who can be asked to work, for each crew that the user leads.
            'assignable' => $assignable,
            'crews' => $crews,
            'crew' => $chosen,
            'mine' => $mine,
            'zone' => $time->getZoneName(),
            // Only for whoever leads a crew.
            'incoming' => [] === $this->currentUser()->getLedCalendarCrews() ? null : $incoming->countWaiting($this->currentUser()->getLedCalendarCrews(), $today),
            'can_add' => array_any($crews, fn (Crew $crew): bool => $this->currentUser()->isEditorOf($crew)),
        ]);
    }

    /** The first step to something new in the calendar is to say which show it is. */
    #[Route('/calendar/new', name: 'app_calendar_pick', methods: ['GET'])]
    public function pick(ShowRepository $shows): Response
    {
        $this->calendarCrews();

        return $this->render('calendar/pick.html.twig', ['shows' => $shows->findForCalendar($this->currentUser())]);
    }

    #[Route('/calendar/links', name: 'app_calendar_links', methods: ['GET'])]
    public function links(Request $request, CalendarLinkRepository $links): Response
    {
        $crews = $this->calendarCrews();
        $found = $links->findBy(['user' => $this->currentUser()]);
        $rows = [];
        foreach ([null, ...$crews] as $crew) {
            $rows[] = ['crew' => $crew, 'link' => array_find($found, static fn (CalendarLink $link): bool => $link->getCrew() === $crew)];
        }

        return $this->render('calendar/links.html.twig', ['rows' => $rows, 'new_link' => $request->getSession()->remove(self::NEW_LINK)]);
    }

    /** Also replaces an address that got into the wrong hands. */
    #[Route('/calendar/links/new', name: 'app_calendar_link_new', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function newLink(Request $request, CalendarLinkRepository $links, EntityManagerInterface $entityManager, ClockInterface $clock, #[MapQueryParameter] string $crew = ''): Response
    {
        $this->calendarCrews();
        $chosen = $this->chooseCrew($crew);
        $link = $links->findOneBy(['user' => $this->currentUser(), 'crew' => $chosen]) ?? new CalendarLink($this->currentUser(), $chosen);
        $token = $link->renew($clock->now());
        $entityManager->persist($link);
        $entityManager->flush();
        $request->getSession()->set(self::NEW_LINK, [
            'crew' => $chosen?->getName(),
            'url' => $this->generateUrl('app_calendar_feed', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);

        return $this->redirectToRoute('app_calendar_links', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/calendar/links/{id:link}/remove', name: 'app_calendar_link_remove', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsCsrfTokenValid(self::ACTION_TOKEN)]
    public function removeLink(CalendarLink $link, EntityManagerInterface $entityManager): Response
    {
        if ($link->getUser() !== $this->currentUser()) {
            throw $this->createNotFoundException();
        }
        $entityManager->remove($link);
        $entityManager->flush();
        $this->addFlash('success', 'calendar.link_removed');

        return $this->redirectToRoute('app_calendar_links', status: Response::HTTP_SEE_OTHER);
    }

    /** Read by programs that can't sign in. The address is the key, see the firewall "calendar". */
    #[Route('/calendar/feed/{token}.ics', name: 'app_calendar_feed', requirements: ['token' => '[A-Za-z0-9_-]{43}'], methods: ['GET'])]
    public function feed(
        Request $request,
        string $token,
        CalendarLinkRepository $links,
        CalendarWriter $writer,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
        LocaleSwitcher $localeSwitcher,
        #[Autowire('%kernel.default_locale%')]
        string $defaultLocale,
    ): Response {
        $link = $links->findByToken($token) ?? throw $this->createNotFoundException();
        $contents = $localeSwitcher->runWithLocale($link->getUser()->getLocale() ?? $defaultLocale, static fn (): string => $writer->write($link));
        if ($link->markRead($clock->now())) {
            $entityManager->flush();
        }

        $response = new Response($contents, headers: [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="cug.ics"',
            'X-Robots-Tag' => 'noindex',
        ]);
        $response->setPrivate()->setMaxAge(900)->setEtag(hash('sha256', $contents));
        $response->isNotModified($request);

        return $response;
    }

    /** @return non-empty-list<Crew> */
    private function calendarCrews(): array
    {
        return $this->currentUser()->getCalendarCrews() ?: throw $this->createNotFoundException();
    }

    /** One of the user's own, or none for all of them. */
    private function chooseCrew(string $id): ?Crew
    {
        return '' === $id ? null : array_find($this->calendarCrews(), static fn (Crew $crew): bool => $crew->getId()->toRfc4122() === $id) ?? throw $this->createNotFoundException();
    }
}
