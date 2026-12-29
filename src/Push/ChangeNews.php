<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Calendar\SiteTime;
use App\Entity\PendingNews;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\NoticeKind;
use App\Notice\Notifier;
use App\Notice\Snapshot;
use App\Repository\AssignmentRepository;
use App\Repository\PendingNewsRepository;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells people that a performance they work on is off, confirmed, somewhere else or at another time,
 * and that they were taken off one.
 *
 * App\EventListener\TellWorkersListener notes it when it happens. Here it waits for a quiet moment, as in WorkNews,
 * and then says only what is still different from what the person knew.
 */
final readonly class ChangeNews
{
    private const string QUIET_SINCE = '-2 minutes';
    private const string AT_LATEST = '-10 minutes';
    private const int LINES = 4;

    public function __construct(
        private PendingNewsRepository $pending,
        private AssignmentRepository $assignments,
        private EntityManagerInterface $entityManager,
        private Notifier $notifier,
        private RecordPresenter $presenter,
        private SiteTime $time,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /** @return int how many people there was something to tell */
    public function send(): int
    {
        $byPerson = [];
        foreach ($this->pending->findAllWaiting() as $news) {
            $byPerson[$news->getUser()->getId()->toRfc4122()][] = $news;
        }
        $now = $this->clock->now();
        $told = 0;
        foreach ($byPerson as $waiting) {
            $since = array_map(static fn (PendingNews $news): \DateTimeImmutable => $news->getCreatedAt(), $waiting);
            if (max($since) > $now->modify(self::QUIET_SINCE) && min($since) > $now->modify(self::AT_LATEST)) {
                continue;
            }
            $user = $waiting[0]->getUser();
            $changed = $this->changed($user, $waiting);
            $removed = $this->removed($user, $waiting);
            // Before sending: rather one that never arrives than the same one every minute.
            foreach ($waiting as $news) {
                $this->entityManager->remove($news);
            }
            $this->entityManager->flush();
            $sent = [] !== $changed && $this->notifier->tell($user, NoticeKind::Changed, fn (): News => $this->writeChanged($changed));
            $sent = ([] !== $removed && $this->notifier->tell($user, NoticeKind::Removed, fn (): News => $this->writeRemoved($removed))) || $sent;
            $told += $sent ? 1 : 0;
        }

        return $told;
    }

    /**
     * @param non-empty-list<PendingNews> $waiting of one person, oldest first
     *
     * @return list<array{Performance, non-empty-list<Snapshot::*>}> what is still different about performances they are expected on, soonest first
     */
    private function changed(User $user, array $waiting): array
    {
        $found = $seen = [];
        foreach ($waiting as $news) {
            $performance = $news->getPerformance();
            $id = $performance->getId()->toRfc4122();
            // The oldest says how it was when they last knew. If it is like that again, there is nothing to tell.
            if (NoticeKind::Changed !== $news->getKind() || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $what = Snapshot::differences($news->getBefore(), $performance);
            $assignment = $this->assignments->findOneOf($user, $performance);
            $crew = $performance->getShow()->getCrew();
            if ([] !== $what && null !== $assignment && !$assignment->isDeclined() && true === $crew?->isCalendarEnabled() && !$this->isOver($performance)) {
                $found[$id] = [$performance, $what];
            }
        }

        return self::soonestFirst(array_values($found));
    }

    /**
     * @param non-empty-list<PendingNews> $waiting
     *
     * @return list<array{Performance}> that are still on, and that they weren't put back on
     */
    private function removed(User $user, array $waiting): array
    {
        $found = [];
        foreach ($waiting as $news) {
            $performance = $news->getPerformance();
            $crew = $performance->getShow()->getCrew();
            if (NoticeKind::Removed === $news->getKind()
                && null === $this->assignments->findOneOf($user, $performance)
                && !$performance->isArchived() && !$performance->isCancelled() && !$this->isOver($performance)
                && null !== $crew && $crew->isCalendarEnabled() && null !== $user->getMembershipIn($crew)
            ) {
                $found[$performance->getId()->toRfc4122()] = [$performance];
            }
        }

        return self::soonestFirst(array_values($found));
    }

    /** @param non-empty-list<array{Performance, non-empty-list<Snapshot::*>}> $changed */
    private function writeChanged(array $changed): News
    {
        [$first, $what] = $changed[0];
        if (1 === \count($changed)) {
            $details = array_map(fn (string $one): string => $this->translator->trans('push.what_'.$one), array_values(array_intersect($what, [Snapshot::VENUE, Snapshot::TIMES])));

            return new News(
                $this->translator->trans('push.'.self::headline($what).'_title', ['show' => $first->getShow()->getTitle()]),
                implode("\n", array_filter([
                    $this->where($first),
                    Snapshot::GONE === $what[0] || Snapshot::CANCELLED === $what[0] ? '' : mb_ucfirst($this->presenter->times($first)),
                    [] === $details ? '' : $this->translator->trans('push.changed_what', ['what' => implode(', ', $details)]),
                ], static fn (string $line): bool => '' !== $line)),
                $this->presenter->url($first),
                'change-'.$first->getId()->toRfc4122(),
            );
        }

        return new News(
            $this->translator->trans('push.changed_title_many', ['count' => \count($changed)]),
            $this->lines(array_map(fn (array $one): string => \sprintf('%s (%s)', $this->line($one[0]), $this->translator->trans('push.short_'.self::headline($one[1]))), $changed)),
            $this->urls->generate('app_calendar', ['month' => $first->getStartsOn()?->format('Y-m'), 'mine' => 1]),
            'change-'.$first->getId()->toRfc4122(),
        );
    }

    /** @param non-empty-list<array{Performance}> $removed */
    private function writeRemoved(array $removed): News
    {
        $first = $removed[0][0];
        if (1 === \count($removed)) {
            return new News($this->translator->trans('push.removed_title', ['show' => $first->getShow()->getTitle()]), $this->where($first), $this->presenter->url($first), 'removed-'.$first->getId()->toRfc4122());
        }

        return new News(
            $this->translator->trans('push.removed_title_many', ['count' => \count($removed)]),
            $this->lines(array_map(fn (array $one): string => $this->line($one[0]), $removed)),
            $this->urls->generate('app_calendar', ['month' => $first->getStartsOn()?->format('Y-m'), 'mine' => 1]),
            'removed-'.$first->getId()->toRfc4122(),
        );
    }

    /**
     * Whether it is on comes before where and when.
     *
     * @param non-empty-list<Snapshot::*> $what
     */
    private static function headline(array $what): string
    {
        return \in_array($what[0], [Snapshot::VENUE, Snapshot::TIMES], true) ? 'changed' : $what[0];
    }

    private function where(Performance $performance): string
    {
        return $this->presenter->dates($performance).', '.$this->presenter->nameAndTown($performance->getVenue());
    }

    private function line(Performance $performance): string
    {
        return \sprintf('%s: %s, %s', $this->presenter->dates($performance), $performance->getShow()->getTitle(), $this->presenter->nameAndTown($performance->getVenue()));
    }

    /** @param list<string> $lines */
    private function lines(array $lines): string
    {
        if (\count($lines) > self::LINES + 1) {
            $lines = [...\array_slice($lines, 0, self::LINES), $this->translator->trans('push.work_more', ['count' => \count($lines) - self::LINES])];
        }

        return implode("\n", $lines);
    }

    private function isOver(Performance $performance): bool
    {
        return ($performance->getEndsOn() ?? $performance->getStartsOn()) < $this->time->today();
    }

    /**
     * @template T of array{Performance, ...}
     *
     * @param list<T> $found
     *
     * @return list<T>
     */
    private static function soonestFirst(array $found): array
    {
        usort($found, static fn (array $one, array $other): int => $one[0]->getStartsOn() <=> $other[0]->getStartsOn());

        return $found;
    }
}
