<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Calendar;

use App\Entity\Performance;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Days and times of performances have no time zone of their own. They are those of the site, APP_TIMEZONE.
 * Days are passed around as midnight in UTC, as Doctrine and the forms do.
 */
final readonly class SiteTime
{
    private \DateTimeZone $zone;

    public function __construct(
        private ClockInterface $clock,
        #[Autowire('%env(APP_TIMEZONE)%')]
        string $zone,
    ) {
        $this->zone = new \DateTimeZone($zone);
    }

    public function getZoneName(): string
    {
        return $this->zone->getName();
    }

    public function today(): \DateTimeImmutable
    {
        return self::day($this->clock->now()->setTimezone($this->zone)->format('Y-m-d'));
    }

    /** The hour that the clocks of the site show, 0 to 23. */
    public function hour(): int
    {
        return (int) $this->clock->now()->setTimezone($this->zone)->format('G');
    }

    /** The day of a moment, written out. Templates do the same with "|date". */
    public function dayOf(\DateTimeImmutable $moment): string
    {
        return $moment->setTimezone($this->zone)->format(DateFormat::DAY);
    }

    /**
     * @param list<Performance> $performances newest first
     *
     * @return array{coming: list<Performance>, past: list<Performance>} what is on or still to come, soonest first, and what is over, newest first
     */
    public function split(array $performances): array
    {
        $today = $this->today();
        $isOver = static fn (Performance $performance): bool => ($performance->getEndsOn() ?? $performance->getStartsOn()) < $today;

        return [
            'coming' => array_reverse(array_values(array_filter($performances, static fn (Performance $performance): bool => !$isOver($performance)))),
            'past' => array_values(array_filter($performances, $isOver)),
        ];
    }

    public static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' 00:00', new \DateTimeZone('UTC'));
    }

    /**
     * From when the crew has to be there until the end, in UTC.
     *
     * @return ?array{\DateTimeImmutable, ?\DateTimeImmutable} null without a time, or for several days
     */
    public function span(Performance $performance): ?array
    {
        $day = $performance->getStartsOn();
        $first = $performance->getCallTime() ?? $performance->getStartTime();
        if (null === $day || null === $first || $performance->isRun()) {
            return null;
        }
        $last = $performance->getEndTime();
        $isNextDay = null !== $last && $last <= $first;

        return [$this->moment($day, $first), null === $last ? null : $this->moment($isNextDay ? $day->modify('+1 day') : $day, $last)];
    }

    private function moment(\DateTimeImmutable $day, \DateTimeImmutable $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day->format('Y-m-d').' '.$time->format('H:i'), $this->zone)->setTimezone(new \DateTimeZone('UTC'));
    }
}
