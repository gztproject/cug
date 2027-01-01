<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Calendar;

use App\Entity\Assignment;
use App\Entity\CalendarLink;
use App\Entity\Performance;
use App\Entity\User;
use App\Enum\Answer;
use App\Enum\PerformanceStatus;
use App\Repository\AssignmentRepository;
use App\Repository\PerformanceRepository;
use App\Service\RecordPresenter;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An iCalendar file (RFC 5545) for the calendars that people already use.
 *
 * It ends up with whoever runs those, so it holds what one needs to be in the right place at the
 * right time, and nothing about colleagues, notes or problems. Those are behind the link in it.
 */
final readonly class CalendarWriter
{
    /** Enough to look up what was, without sending years of it every hour. */
    private const string BACK_TO = '-3 months';

    public function __construct(
        private PerformanceRepository $performances,
        private AssignmentRepository $assignments,
        private RecordPresenter $presenter,
        private SiteTime $time,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * Asks again what the user may see. Somebody who can't see anything any more gets an empty
     * calendar instead of an error, because programs keep the old one after an error.
     */
    public function write(CalendarLink $link): string
    {
        $user = $link->getUser();
        $crew = $link->getCrew();
        $crews = $user->isActive() ? $user->getCalendarCrews() : [];
        if (null !== $crew) {
            $crews = \in_array($crew, $crews, true) ? [$crew] : [];
        }
        $today = $this->time->today();
        $performances = $this->performances->findInCalendar($user, $crews, $today, $today->modify(self::BACK_TO), onlyAssigned: null === $crew);
        $assignments = $this->assignments->findAt($performances);

        $name = null === $crew ? $this->translator->trans('calendar.name_own') : $this->translator->trans('calendar.name_crew', ['crew' => $crew->getName()]);
        $calendar = new VCalendar(['PRODID' => '-//CUG//CUG//EN', 'NAME' => $name, 'X-WR-CALNAME' => $name]);
        $calendar->add('REFRESH-INTERVAL', 'PT1H', ['VALUE' => 'DURATION']);
        $calendar->add('X-PUBLISHED-TTL', 'PT1H');
        foreach ($performances as $performance) {
            $own = array_find($assignments[$performance->getId()->toRfc4122()] ?? [], static fn (Assignment $assignment): bool => $assignment->isFor($user) && !$assignment->isDeclined());
            $event = $calendar->add('VEVENT', $this->describe($performance, $own));
            \assert($event instanceof VEvent);
            foreach ($this->when($performance) as $name => [$moment, $kind]) {
                $event->add($name, $moment, $kind);
            }
        }

        return $calendar->serialize();
    }

    /**
     * One performance, to put into a calendar by hand. For whoever is asked to come and doesn't want the whole feed.
     *
     * @param bool $timed days alone where the crew doesn't use the calendar, as on its pages
     */
    public function writeOne(Performance $performance, User $user, bool $timed): string
    {
        $own = array_find($this->assignments->findAt([$performance])[$performance->getId()->toRfc4122()] ?? [], static fn (Assignment $assignment): bool => $assignment->isFor($user) && !$assignment->isDeclined());
        // PUBLISH: something to add, not an invitation to answer.
        $calendar = new VCalendar(['PRODID' => '-//CUG//CUG//EN', 'METHOD' => 'PUBLISH']);
        $event = $calendar->add('VEVENT', [...$this->describe($performance, $timed ? $own : null, $timed), 'TRANSP' => $performance->isCancelled() ? 'TRANSPARENT' : 'OPAQUE']);
        \assert($event instanceof VEvent);
        foreach ($this->when($performance, $timed) as $name => [$moment, $kind]) {
            $event->add($name, $moment, $kind);
        }

        return $calendar->serialize();
    }

    /** @return array<string, string|\DateTimeImmutable> */
    private function describe(Performance $performance, ?Assignment $own, bool $timed = true): array
    {
        $show = $performance->getShow();
        $url = $this->urls->generate('app_performance_show', ['id' => $performance->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
        // Somebody who hasn't said yet whether they come has it in their calendar as a question.
        $isAsked = Answer::Asked === $own?->getAnswer() && PerformanceStatus::Confirmed === $performance->getStatus();
        $word = $isAsked ? 'answer.in_calendar' : $performance->getStatus()->label();

        return [
            'UID' => $performance->getId()->toRfc4122(),
            'DTSTAMP' => $performance->getUpdatedAt(),
            // Also in words: not every program shows a date that is only held or off any differently.
            'SUMMARY' => PerformanceStatus::Confirmed === $performance->getStatus() && !$isAsked ? $show->getTitle() : $this->translator->trans($word).': '.$show->getTitle(),
            'STATUS' => match ($performance->getStatus()) {
                PerformanceStatus::Option => 'TENTATIVE',
                PerformanceStatus::Confirmed => $isAsked ? 'TENTATIVE' : 'CONFIRMED',
                PerformanceStatus::Cancelled => 'CANCELLED',
            },
            'LOCATION' => $this->describePlace($performance),
            'DESCRIPTION' => implode("\n", array_filter([
                $timed ? $this->presenter->times($performance) : '',
                null === $own?->getTask() ? '' : $this->translator->trans('calendar.your_task', ['task' => $own->getTask()]),
                $show->getCompany(),
                $url,
            ], static fn (?string $line): bool => null !== $line && '' !== $line)),
            'URL' => $url,
            'CATEGORIES' => (string) $show->getCrew()?->getName(),
            // Other people's work doesn't make this person busy, and neither does a date that is off.
            'TRANSP' => null === $own || $performance->isCancelled() ? 'TRANSPARENT' : 'OPAQUE',
        ];
    }

    /** @return array<string, array{\DateTimeImmutable, array<string, string>}> */
    private function when(Performance $performance, bool $timed = true): array
    {
        $span = $timed ? $this->time->span($performance) : null;
        if (null !== $span) {
            return ['DTSTART' => [$span[0], []], ...(null === $span[1] ? [] : ['DTEND' => [$span[1], []]])];
        }
        $first = $performance->getStartsOn() ?? throw new \LogicException('A saved performance always has a day.');
        $last = $performance->isRun() ? $performance->getEndsOn() ?? $first : $first;

        // Whole days end on the day after.
        return ['DTSTART' => [$first, ['VALUE' => 'DATE']], 'DTEND' => [$last->modify('+1 day'), ['VALUE' => 'DATE']]];
    }

    private function describePlace(Performance $performance): string
    {
        $venue = $performance->getVenue();

        return implode(', ', array_filter(null === $venue ? [$performance->getPlaceName(), $performance->getPlaceAddress()] : [
            $venue->getName(),
            $venue->hasSeveralSpaces() ? $performance->getSpace()?->getName() : null,
            $venue->getAddress(),
            $venue->getPostalTown(),
            null === $venue->getCountry() ? null : \Locale::getDisplayRegion('-'.$venue->getCountry(), $this->translator->getLocale()),
        ], static fn (?string $part): bool => null !== $part && '' !== $part));
    }
}
