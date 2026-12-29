<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Entity\Contact;
use App\Entity\Crew;
use App\Entity\User;
use App\Enum\Answer;
use App\Enum\NoticeKind;
use App\Notice\Notifier;
use App\Repository\AssignmentRepository;
use App\Repository\CrewMembershipRepository;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What is told because of the time, and not because somebody did something:
 * the evening before a performance, an answer that is still missing, and, to whoever leads, answers that are missing close to the date.
 *
 * Each of them once for an assignment, and none at night.
 */
final readonly class ReminderNews
{
    /** The evening before, when people pack. Not later than this, or it wakes them. */
    private const int EVENING_FROM = 18;
    private const int EVENING_UNTIL = 22;
    private const int DAY_FROM = 9;
    private const int DAY_UNTIL = 20;
    /** Long enough to have seen the question, short enough to still find somebody else. */
    private const string NUDGE_AFTER = '-2 days';
    /** From here on, a missing answer is the lead's problem. */
    private const string CHASE_WITHIN = '+7 days';
    private const string CHASE_AFTER = '-1 day';
    private const int LINES = 4;

    public function __construct(
        private AssignmentRepository $assignments,
        private CrewMembershipRepository $memberships,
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
        $hour = $this->time->hour();
        $told = 0;
        if ($hour >= self::EVENING_FROM && $hour < self::EVENING_UNTIL) {
            $told += $this->remind();
        }
        if ($hour >= self::DAY_FROM && $hour < self::DAY_UNTIL) {
            $told += $this->nudge() + $this->chase();
        }

        return $told;
    }

    /** Tomorrow's work, to everybody who is expected there. */
    private function remind(): int
    {
        $now = $this->clock->now();
        $today = $this->time->today();
        // Told about it this afternoon: they know.
        $heardLately = $today->modify('+12 hours');
        $byPerson = [];
        foreach ($this->assignments->findToRemind($today->modify('+1 day')) as $assignment) {
            $heard = $assignment->getAnnouncedAt();
            $user = $assignment->getUser();
            if (null !== $user && null !== $heard && $heard < $heardLately && $this->concerns($assignment, $user)) {
                $byPerson[$user->getId()->toRfc4122()][] = $assignment;
            }
            $assignment->markReminded($now);
        }

        return $this->tellEach($byPerson, NoticeKind::Reminder, $this->writeReminder(...));
    }

    /** Once more to whoever was asked a while ago and hasn't said anything. */
    private function nudge(): int
    {
        $now = $this->clock->now();
        $byPerson = [];
        foreach ($this->assignments->findToNudge($now->modify(self::NUDGE_AFTER), $this->time->today()) as $assignment) {
            $user = $assignment->getUser();
            if (null !== $user && $this->concerns($assignment, $user)) {
                $byPerson[$user->getId()->toRfc4122()][] = $assignment;
            }
            $assignment->markNudged($now);
        }

        return $this->tellEach($byPerson, NoticeKind::Nudge, $this->writeNudge(...));
    }

    /** To whoever leads a crew: who hasn't answered for something that is close. */
    private function chase(): int
    {
        $now = $this->clock->now();
        $today = $this->time->today();
        $byCrew = [];
        foreach ($this->assignments->findUnansweredSoon($today, $today->modify(self::CHASE_WITHIN), $now->modify(self::CHASE_AFTER)) as $assignment) {
            $person = $assignment->getPerson();
            if ($person instanceof Contact || $this->concerns($assignment, $person)) {
                $byCrew[$assignment->getCrew()->getId()->toRfc4122()][] = $assignment;
            }
            $assignment->markChased($now);
        }
        $this->entityManager->flush();

        $told = 0;
        foreach ($byCrew as $assignments) {
            $assignments = array_values(array_filter($assignments, static fn (Assignment $assignment): bool => !$assignment->getPerformance()->isCancelled() && $assignment->stillCounts($today)));
            foreach ([] === $assignments ? [] : $this->memberships->findLeads($assignments[0]->getCrew()) as $lead) {
                // Their own missing answer is asked of them, not reported to them.
                $others = array_values(array_filter($assignments, static fn (Assignment $assignment): bool => !$assignment->isFor($lead)));
                if ([] !== $others && $this->notifier->tell($lead, NoticeKind::Unanswered, fn (): News => $this->writeUnanswered($others[0]->getCrew(), $others))) {
                    ++$told;
                }
            }
        }

        return $told;
    }

    /** Whether this person still has to do with it: the date is on, and they are in the crew that plans it. */
    private function concerns(Assignment $assignment, User $user): bool
    {
        return !$assignment->getPerformance()->isCancelled()
            && $assignment->stillCounts($this->time->today())
            && null !== $user->getMembershipIn($assignment->getCrew());
    }

    /**
     * @param array<string, non-empty-list<Assignment>>  $byPerson
     * @param \Closure(non-empty-list<Assignment>): News $write
     */
    private function tellEach(array $byPerson, NoticeKind $kind, \Closure $write): int
    {
        // Before sending: rather one that never arrives than the same one every minute.
        $this->entityManager->flush();
        $told = 0;
        foreach ($byPerson as $assignments) {
            $user = $assignments[0]->getUser() ?? throw new \LogicException('Only people with an account are told.');
            $told += $this->notifier->tell($user, $kind, static fn (): News => $write($assignments)) ? 1 : 0;
        }

        return $told;
    }

    /** @param non-empty-list<Assignment> $assignments */
    private function writeReminder(array $assignments): News
    {
        $first = $assignments[0]->getPerformance();
        if (1 === \count($assignments)) {
            $task = $assignments[0]->getTask();

            return new News(
                $this->translator->trans('push.reminder_title', ['show' => $first->getShow()->getTitle()]),
                implode("\n", array_filter([
                    $this->presenter->nameAndTown($first->getVenue()),
                    mb_ucfirst($this->presenter->times($first)),
                    null === $task ? '' : $this->translator->trans('calendar.your_task', ['task' => $task]),
                    Answer::Asked === $assignments[0]->getAnswer() ? $this->translator->trans('push.reminder_unanswered') : '',
                ], static fn (string $line): bool => '' !== $line)),
                $this->presenter->url($first),
                'reminder-'.$first->getId()->toRfc4122(),
            );
        }

        return new News(
            $this->translator->trans('push.reminder_title_many', ['count' => \count($assignments)]),
            $this->lines(array_map(fn (Assignment $assignment): string => implode(', ', array_filter([
                $assignment->getPerformance()->getShow()->getTitle(),
                $this->presenter->nameAndTown($assignment->getPerformance()->getVenue()),
                $this->presenter->times($assignment->getPerformance()),
            ], static fn (string $part): bool => '' !== $part)), $assignments)),
            $this->urls->generate('app_home'),
            'reminder-'.$first->getId()->toRfc4122(),
        );
    }

    /** @param non-empty-list<Assignment> $assignments */
    private function writeNudge(array $assignments): News
    {
        $first = $assignments[0]->getPerformance();
        if (1 === \count($assignments)) {
            return new News(
                $this->translator->trans('push.nudge_title', ['show' => $first->getShow()->getTitle()]),
                $this->presenter->dates($first).', '.$this->presenter->nameAndTown($first->getVenue()),
                $this->presenter->url($first),
                'nudge-'.$first->getId()->toRfc4122(),
            );
        }

        return new News(
            $this->translator->trans('push.ask_title_many', ['count' => \count($assignments)]),
            $this->lines(array_map(fn (Assignment $assignment): string => $this->line($assignment), $assignments)),
            $this->urls->generate('app_home', ['_fragment' => 'answers']),
            'nudge-'.$first->getId()->toRfc4122(),
        );
    }

    /** @param non-empty-list<Assignment> $assignments of one crew, without the lead's own */
    private function writeUnanswered(Crew $crew, array $assignments): News
    {
        $byPerformance = [];
        foreach ($assignments as $assignment) {
            $byPerformance[$assignment->getPerformance()->getId()->toRfc4122()][] = $assignment;
        }

        return new News(
            $this->translator->trans('push.unanswered_title', ['count' => \count($assignments), 'crew' => $crew->getName()]),
            $this->lines(array_values(array_map(fn (array $same): string => \sprintf(
                '%s: %s',
                implode(', ', array_map(static fn (Assignment $assignment): string => $assignment->getPerson()->getName(), $same)),
                $this->line($same[0]),
            ), $byPerformance))),
            $this->urls->generate('app_home', ['_fragment' => 'chase']),
            'unanswered-'.$assignments[0]->getId()->toRfc4122(),
        );
    }

    private function line(Assignment $assignment): string
    {
        $performance = $assignment->getPerformance();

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
}
