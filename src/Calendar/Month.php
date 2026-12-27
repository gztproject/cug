<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Calendar;

use App\Entity\Performance;

/** A month as whole weeks from Monday, with what is on each day. */
final readonly class Month
{
    public \DateTimeImmutable $first;
    /** The Monday that the page begins with, and the Sunday that it ends with. */
    public \DateTimeImmutable $from;
    public \DateTimeImmutable $to;

    public function __construct(\DateTimeImmutable $day)
    {
        $this->first = SiteTime::day($day->format('Y-m-01'));
        $this->from = $this->first->modify('monday this week');
        $this->to = $this->first->modify('last day of this month')->modify('sunday this week');
    }

    /** @param string $month such as "2027-01"; anything else is the month of $today */
    public static function read(string $month, \DateTimeImmutable $today): self
    {
        return new self(1 === preg_match('/^(19|20|21)\d\d-(0[1-9]|1[0-2])$/', $month) ? SiteTime::day($month.'-01') : $today);
    }

    public function getPrevious(): string
    {
        return $this->first->modify('-1 month')->format('Y-m');
    }

    public function getNext(): string
    {
        return $this->first->modify('+1 month')->format('Y-m');
    }

    /**
     * @param list<Performance> $performances
     *
     * @return list<array{day: \DateTimeImmutable, inMonth: bool, isToday: bool, isPast: bool, performances: list<Performance>}>
     */
    public function fill(array $performances, \DateTimeImmutable $today): array
    {
        $days = [];
        for ($day = $this->from; $day <= $this->to; $day = $day->modify('+1 day')) {
            $days[] = [
                'day' => $day,
                'inMonth' => $day->format('Y-m') === $this->first->format('Y-m'),
                'isToday' => $day->format('Y-m-d') === $today->format('Y-m-d'),
                'isPast' => $day < $today,
                'performances' => array_values(array_filter($performances, static fn (Performance $performance): bool => $performance->getStartsOn() <= $day && ($performance->getEndsOn() ?? $performance->getStartsOn()) >= $day)),
            ];
        }

        return $days;
    }
}
