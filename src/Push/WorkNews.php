<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Entity\Performance;
use App\Entity\User;
use App\Repository\AssignmentRepository;
use App\Repository\PerformanceRepository;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells people that they were assigned to a performance.
 *
 * It waits until nobody has changed anything about them for a while. A tick that is taken back at
 * once is then never heard of, and ten dates of one show make one notification.
 */
final readonly class WorkNews
{
    private const string QUIET_SINCE = '-2 minutes';
    /** Somebody who plans for an hour doesn't keep people waiting that long. */
    private const string AT_LATEST = '-10 minutes';
    private const int LINES = 4;

    public function __construct(
        private AssignmentRepository $assignments,
        private PerformanceRepository $performances,
        private EntityManagerInterface $entityManager,
        private Pusher $pusher,
        private RecordPresenter $presenter,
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
        $byPerson = [];
        foreach ($this->assignments->findUnannounced() as $assignment) {
            $byPerson[$assignment->getUser()->getId()->toRfc4122()][] = $assignment;
        }
        $now = $this->clock->now();
        $told = 0;
        foreach ($byPerson as $assignments) {
            $since = array_map(static fn (Assignment $assignment): \DateTimeImmutable => $assignment->getCreatedAt(), $assignments);
            if (max($since) > $now->modify(self::QUIET_SINCE) && min($since) > $now->modify(self::AT_LATEST)) {
                continue;
            }
            $user = $assignments[0]->getUser();
            $performances = $this->worthTelling($user, $assignments);
            // Before sending: rather one that never arrives than the same one every minute.
            foreach ($assignments as $assignment) {
                $assignment->markAnnounced($now);
            }
            $this->entityManager->flush();
            if ([] !== $performances) {
                $this->pusher->send($user, $this->localeSwitcher->runWithLocale($user->getLocale() ?? $this->defaultLocale, fn (): News => $this->write($performances)));
                ++$told;
            }
        }

        return $told;
    }

    /**
     * What is in their calendar and still to come, unless they put themselves there.
     *
     * @param non-empty-list<Assignment> $assignments of this person
     *
     * @return list<array{Performance, ?string}> with what they do there, soonest first
     */
    private function worthTelling(User $user, array $assignments): array
    {
        $crews = $user->isActive() ? $user->getCalendarCrews() : [];
        if ([] === $crews) {
            return [];
        }
        $today = $this->time->today();
        $found = [];
        foreach ($this->performances->findInCalendar($user, $crews, $today, $today, onlyAssigned: true) as $performance) {
            $assignment = array_find($assignments, static fn (Assignment $assignment): bool => $assignment->getPerformance() === $performance && $assignment->getCrew() === $performance->getShow()->getCrew());
            if (null !== $assignment && $assignment->getCreatedBy() !== $user && !$performance->isCancelled()) {
                $found[] = [$performance, $assignment->getTask()];
            }
        }

        return $found;
    }

    /** @param non-empty-list<array{Performance, ?string}> $work */
    private function write(array $work): News
    {
        [$first, $task] = $work[0];
        if (1 === \count($work)) {
            return new News(
                $this->translator->trans('push.work_title', ['show' => $first->getShow()->getTitle()]),
                implode("\n", array_filter([
                    $this->presenter->dates($first).', '.$this->presenter->nameAndTown($first->getVenue()),
                    mb_ucfirst($this->presenter->times($first)),
                    null === $task ? '' : $this->translator->trans('calendar.your_task', ['task' => $task]),
                ], static fn (string $line): bool => '' !== $line)),
                $this->presenter->url($first),
                'work-'.$first->getId()->toRfc4122(),
            );
        }

        $lines = array_map(fn (array $one): string => \sprintf('%s: %s, %s', $this->presenter->dates($one[0]), $one[0]->getShow()->getTitle(), $this->presenter->nameAndTown($one[0]->getVenue())), $work);
        if (\count($lines) > self::LINES + 1) {
            $lines = [...\array_slice($lines, 0, self::LINES), $this->translator->trans('push.work_more', ['count' => \count($lines) - self::LINES])];
        }

        return new News(
            $this->translator->trans('push.work_title_many', ['count' => \count($work)]),
            implode("\n", $lines),
            $this->urls->generate('app_calendar', ['month' => $first->getStartsOn()?->format('Y-m'), 'mine' => 1]),
            'work-'.$first->getId()->toRfc4122(),
        );
    }
}
