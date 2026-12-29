<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Push;

use App\Calendar\SiteTime;
use App\Entity\Assignment;
use App\Repository\AssignmentRepository;
use App\Repository\CrewMembershipRepository;
use App\Service\RecordPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Tells whoever leads a crew what somebody answered to being put on a performance.
 *
 * Only what the person said themselves: a lead who enters an answer after a phone call knows it already.
 * A no is something to act on, so it is sent to every lead; a yes is the ordinary case and is only read in the calendar.
 */
final readonly class AnswerNews
{
    public function __construct(
        private AssignmentRepository $assignments,
        private CrewMembershipRepository $memberships,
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
            foreach ($this->memberships->findLeads($assignment->getCrew()) as $lead) {
                // Nobody is told what they said themselves.
                if ($lead !== $person) {
                    $this->pusher->send($lead, $this->localeSwitcher->runWithLocale($lead->getLocale() ?? $this->defaultLocale, fn (): News => $this->write($assignment, $person->getName())));
                    ++$told;
                }
            }
        }

        return $told;
    }

    /** A no to something that is still to come, from the crew that keeps the show. */
    private function isWorthTelling(Assignment $assignment): bool
    {
        $performance = $assignment->getPerformance();

        return $assignment->isDeclined()
            && !$performance->isArchived()
            && !$performance->isCancelled()
            && $performance->getShow()->getCrew() === $assignment->getCrew()
            && $assignment->getCrew()->isCalendarEnabled()
            && ($performance->getEndsOn() ?? $performance->getStartsOn()) >= $this->time->today();
    }

    private function write(Assignment $assignment, string $name): News
    {
        $performance = $assignment->getPerformance();

        return new News(
            $this->translator->trans('push.declined_title', ['name' => $name, 'show' => $performance->getShow()->getTitle()]),
            implode("\n", array_filter([
                $this->presenter->dates($performance).', '.$this->presenter->nameAndTown($performance->getVenue()),
                $assignment->getReason(),
            ], static fn (?string $line): bool => null !== $line && '' !== $line)),
            $this->urls->generate('app_performance_people', ['id' => $performance->getId()]),
            'answer-'.$assignment->getId()->toRfc4122(),
        );
    }
}
