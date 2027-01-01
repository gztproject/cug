<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use App\Calendar\DateFormat;
use App\Entity\Assignment;
use App\Entity\Attachment;
use App\Entity\Contact;
use App\Entity\EquipmentItem;
use App\Entity\Patch;
use App\Entity\Performance;
use App\Entity\SeatingPlan;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Enum\Answer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/** What a record is called and which page it is on, the same for every kind. */
final readonly class RecordPresenter
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    #[AsTwigFunction('record_url')]
    public function url(Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance $record, ?string $fragment = null): string
    {
        [$route, $page] = match (true) {
            $record instanceof Venue => ['app_venue_show', $record],
            $record instanceof Contact => ['app_contact_show', $record],
            $record instanceof Attachment => ['app_attachment_show', $record],
            $record instanceof Patch => ['app_patch_show', $record],
            $record instanceof SeatingPlan => ['app_seating_show', $record],
            $record instanceof Show => ['app_show_show', $record],
            $record instanceof Performance => ['app_performance_show', $record],
            default => ['app_venue_show', $record->getVenue()],
        };

        return $this->urls->generate($route, ['id' => $page->getId(), '_fragment' => $fragment]);
    }

    #[AsTwigFunction('record_name')]
    public function name(Venue|Space|EquipmentItem|Contact|Attachment|Patch|SeatingPlan|Show|Performance $record): string
    {
        return match (true) {
            $record instanceof EquipmentItem => $record->getFullName(),
            $record instanceof Attachment, $record instanceof Show => $record->getTitle(),
            $record instanceof Performance => \sprintf('%s, %s', $record->getShow()->getTitle(), $this->whereAndWhen($record)),
            default => $record->getName(),
        };
    }

    #[AsTwigFilter('where_and_when')]
    public function whereAndWhen(Performance $performance): string
    {
        return \sprintf('%s, %s', $performance->getPlaceLabel(), $this->dates($performance));
    }

    /** "zbor 14:00, začetek 19:30, konec 22:00", as far as it is known. */
    #[AsTwigFilter('times')]
    public function times(Performance $performance): string
    {
        $times = [];
        foreach (['call' => $performance->getCallTime(), 'start' => $performance->getStartTime(), 'end' => $performance->getEndTime()] as $what => $time) {
            if (null !== $time) {
                $times[] = $this->translator->trans('performance.at_'.$what, ['time' => $time->format(DateFormat::TIME)]);
            }
        }

        return implode(', ', $times);
    }

    /**
     * "Ana, Vida (waiting), Jan (can't)", or that there is nobody yet. A yes is the ordinary case and isn't said.
     *
     * @param list<Assignment> $assignments
     */
    #[AsTwigFilter('who_works')]
    public function whoWorks(array $assignments): string
    {
        return [] === $assignments
            ? $this->translator->trans('calendar.nobody_yet')
            : implode(', ', array_map(fn (Assignment $assignment): string => Answer::Accepted === $assignment->getAnswer()
                ? $assignment->getPerson()->getName()
                : \sprintf('%s (%s)', $assignment->getPerson()->getName(), $this->translator->trans('answer.short_'.$assignment->getAnswer()->value)), $assignments));
    }

    /**
     * The same for the menu in the calendar, which adds and removes people.
     *
     * @param list<Assignment> $assignments
     *
     * @return object with one field for each person, by id, also when there is none
     */
    #[AsTwigFunction('working')]
    public function working(array $assignments): object
    {
        $people = [];
        foreach ($assignments as $assignment) {
            $people[$assignment->getPerson()->getId()->toRfc4122()] = [
                'name' => $assignment->getPerson()->getName(),
                'task' => $assignment->getTask() ?? '',
                'answer' => $assignment->getAnswer()->value,
                'outside' => null === $assignment->getUser(),
            ];
        }

        return (object) $people;
    }

    /** "12. 3. 2026", or "12. 3. – 14. 3. 2026" for several days. */
    /** "Kulturni dom, Krško", but not "Gledališče Krško, Krško". */
    #[AsTwigFilter('name_and_town')]
    public function nameAndTown(Venue $venue): string
    {
        return implode(', ', array_filter([$venue->getName(), $this->townBeside($venue)]));
    }

    /** The town, unless the name says it already. */
    #[AsTwigFilter('town_beside')]
    public function townBeside(Venue $venue): ?string
    {
        $town = $venue->getCity();

        return null === $town || false !== mb_stripos($venue->getName(), $town) ? null : $town;
    }

    /** Where a performance is, for a list: its venue as nameAndTown() says it, or the place of one that isn't at a venue. */
    #[AsTwigFilter('where')]
    public function where(Performance $performance): string
    {
        $venue = $performance->getVenue();

        return null === $venue ? $performance->getPlaceLabel() : $this->nameAndTown($venue);
    }

    #[AsTwigFilter('dates')]
    public function dates(Performance $performance): string
    {
        $start = $performance->getStartsOn();
        $end = $performance->getEndsOn();
        if (null === $start) {
            return '';
        }
        if (null === $end || $end <= $start) {
            return $start->format(DateFormat::DAY);
        }
        $isOneYear = $start->format('Y') === $end->format('Y');

        return $start->format($isOneYear ? 'j. n.' : DateFormat::DAY).' – '.$end->format(DateFormat::DAY);
    }
}
