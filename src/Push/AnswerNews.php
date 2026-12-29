<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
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
 * Tells whoever leads a crew what somebody answered to being put on a performance.
 *
 * Only what the person said themselves: a lead who enters an answer after a phone call knows it already.
 * A no is something to act on. A yes is the ordinary case, and is only sent to a lead who chose to hear of those too.
 */
final readonly class AnswerNews
{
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
        $answers = $this->assignments->findUntoldAnswers();
        // Before sending: rather one that never arrives than the same one every minute.
        foreach ($answers as $assignment) {
            $assignment->markAnswerTold($this->clock->now());
        }
        $this->entityManager->flush();

        $told = 0;
        foreach ($answers as $assignment) {
            $person = $assignment->getUser();
            if (null === $person || !$this->isWorthTelling($assignment)) {
                continue;
            }
            $kind = $assignment->isDeclined() ? NoticeKind::Declined : NoticeKind::Accepted;
            foreach ($this->memberships->findLeads($assignment->getCrew()) as $lead) {
                // Nobody is told what they said themselves.
                if ($lead !== $person && $this->notifier->tell($lead, $kind, fn (): News => $this->write($assignment, $person->getName()))) {
                    ++$told;
                }
            }
        }

        return $told;
    }

    /** An answer about something that is still to come, from the crew that keeps the show. */
    private function isWorthTelling(Assignment $assignment): bool
    {
        return Answer::Asked !== $assignment->getAnswer() && !$assignment->getPerformance()->isCancelled() && $assignment->stillCounts($this->time->today());
    }

    private function write(Assignment $assignment, string $name): News
    {
        $performance = $assignment->getPerformance();

        return new News(
            $this->translator->trans($assignment->isDeclined() ? 'push.declined_title' : 'push.accepted_title', ['name' => $name, 'show' => $performance->getShow()->getTitle()]),
            implode("\n", array_filter([
                $this->presenter->dates($performance).', '.$this->presenter->nameAndTown($performance->getVenue()),
                $assignment->getReason(),
            ], static fn (?string $line): bool => null !== $line && '' !== $line)),
            $this->urls->generate('app_performance_people', ['id' => $performance->getId()]),
            'answer-'.$assignment->getId()->toRfc4122(),
        );
    }
}
