<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Calendar\DateFormat;
use App\Calendar\SiteTime;
use App\Entity\Crew;
use App\Entity\IncomingEvent;
use App\Entity\User;
use App\Repository\CrewMembershipRepository;
use App\Repository\IncomingEventRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Tells whoever leads a crew that something from a shared calendar waits for them. One notification for each crew, however much it is. */
final readonly class IncomingNews
{
    private const int LINES = 4;

    public function __construct(
        private IncomingEventRepository $events,
        private CrewMembershipRepository $memberships,
        private EntityManagerInterface $entityManager,
        private Pusher $pusher,
        private SiteTime $time,
        private ClockInterface $clock,
        private LocaleSwitcher $localeSwitcher,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
        #[Autowire('%kernel.default_locale%')]
        private string $defaultLocale,
    ) {
    }

    /** @return int how many people there was something to tell */
    public function send(): int
    {
        $byCrew = [];
        foreach ($this->events->findUnannounced($this->time->today()) as $event) {
            $byCrew[$event->getCalendar()->getCrew()->getId()->toRfc4122()][] = $event;
            // Before sending: rather one that never arrives than the same one every minute.
            $event->markAnnounced($this->clock->now());
        }
        $this->entityManager->flush();

        $told = 0;
        foreach ($byCrew as $events) {
            $crew = $events[0]->getCalendar()->getCrew();
            foreach ($this->memberships->findLeads($crew) as $lead) {
                $news = array_values(array_filter($events, static fn (IncomingEvent $event): bool => !self::sawIt($lead, $event)));
                if ([] !== $news) {
                    $this->pusher->send($lead, $this->localeSwitcher->runWithLocale($lead->getLocale() ?? $this->defaultLocale, fn (): News => $this->write($crew, $news)));
                    ++$told;
                }
            }
        }

        return $told;
    }

    /** Whoever adds a calendar is shown at once what is in it. */
    private static function sawIt(User $lead, IncomingEvent $event): bool
    {
        $calendar = $event->getCalendar();

        return $calendar->getCreatedBy() === $lead && $event->getFirstSeenAt() <= $calendar->getCreatedAt()->modify('+1 minute');
    }

    /** @param non-empty-list<IncomingEvent> $events */
    private function write(Crew $crew, array $events): News
    {
        $lines = array_map(fn (IncomingEvent $event): string => $this->translator->trans('push.incoming_'.$event->getState()->value, [
            'title' => '' === $event->getTitle() ? $this->translator->trans('incoming.untitled') : $event->getTitle(),
            'date' => $event->getStartsOn()->format(DateFormat::DAY),
        ]), $events);
        if (\count($lines) > self::LINES + 1) {
            $lines = [...\array_slice($lines, 0, self::LINES), $this->translator->trans('push.work_more', ['count' => \count($lines) - self::LINES])];
        }

        return new News(
            $this->translator->trans('push.incoming_title', ['crew' => $crew->getName(), 'count' => \count($events)]),
            implode("\n", $lines),
            $this->urls->generate('app_calendar_incoming'),
            // Not one that takes the place of the last: what that one was about may still wait.
            'incoming-'.$events[0]->getId()->toRfc4122(),
        );
    }
}
