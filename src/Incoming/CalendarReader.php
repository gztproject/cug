<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Calendar\SiteTime;
use App\Enum\CalendarProblem;
use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\Property;
use Sabre\VObject\Property\ICalendar\DateTime as DateTimeProperty;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Settings;

/** Reads an iCalendar file (RFC 5545): what is in it from today on, with each event of one that repeats. */
final readonly class CalendarReader
{
    private const string UNTIL = '+18 months';
    private const int MOST_EVENTS = 1000;
    /** For one event that repeats, counted from its beginning, which may be decades ago. */
    private const int MOST_REPEATS = 20000;
    private const int SECONDS = 20;
    private const int LONGEST_TITLE = 300;
    private const int LONGEST_TEXT = 8000;

    public function __construct(private SiteTime $time)
    {
    }

    /**
     * @return array{name: ?string, events: list<SourceEvent>} the soonest first
     *
     * @throws CalendarUnreadable
     */
    public function read(string $contents): array
    {
        $today = $this->time->today();
        try {
            $calendar = Reader::read($this->withoutPast($contents, $today), Reader::OPTION_FORGIVING);
        } catch (\Throwable) {
            throw new CalendarUnreadable(CalendarProblem::NotACalendar);
        }
        if (!$calendar instanceof VCalendar) {
            throw new CalendarUnreadable(CalendarProblem::NotACalendar);
        }

        $series = [];
        foreach ($calendar->select('VEVENT') as $event) {
            $uid = $event instanceof VEvent ? self::value($event, 'UID') : null;
            if ($event instanceof VEvent && null !== $uid && null !== self::value($event, 'DTSTART')) {
                $series[$uid][] = $event;
            }
        }
        $events = [];
        $deadline = microtime(true) + self::SECONDS;
        $limit = Settings::$maxRecurrences;
        Settings::$maxRecurrences = self::MOST_REPEATS;
        try {
            foreach ($series as $uid => $some) {
                try {
                    foreach ($this->expand($some, $today, $deadline) as $event) {
                        $read = $this->event((string) $uid, $event, self::repeats($some));
                        if (null !== $read && ($read->endsOn ?? $read->startsOn) >= $today) {
                            // The key is unique in the database, and a careless calendar may have it twice.
                            $events[$read->key] = $read;
                        }
                    }
                } catch (\Throwable) {
                    // One that makes no sense must not hide the others.
                }
            }
        } finally {
            Settings::$maxRecurrences = $limit;
        }
        usort($events, static fn (SourceEvent $a, SourceEvent $b): int => [$a->startsOn, $a->startTime, $a->key] <=> [$b->startsOn, $b->startTime, $b->key]);
        $name = self::value($calendar, 'X-WR-CALNAME') ?? self::value($calendar, 'NAME') ?? '';

        return ['name' => self::line($name, 160), 'events' => \array_slice($events, 0, self::MOST_EVENTS)];
    }

    /**
     * A calendar that has been in use for ten years is mostly past. Taking that out before anything
     * looks at it closely saves most of the time and the memory.
     */
    private function withoutPast(string $contents, \DateTimeImmutable $today): string
    {
        // Two days, because neither time zones nor midnight matter then.
        $before = $today->modify('-2 days')->format('Ymd');
        $kept = '';
        $from = 0;
        while (false !== $start = strpos($contents, 'BEGIN:VEVENT', $from)) {
            $end = strpos($contents, 'END:VEVENT', $start);
            if (false === $end) {
                break;
            }
            $end += \strlen('END:VEVENT');
            $event = substr($contents, $start, $end - $start);
            $isPast = 1 !== preg_match('/^(RRULE|RDATE|RECURRENCE-ID|DURATION)\b/m', $event)
                && preg_match_all('/^DT(?:START|END)\b[^:\r\n]*:(\d{8})/m', $event, $days) > 0
                && array_all($days[1], static fn (string $day): bool => $day < $before);
            $kept .= substr($contents, $from, $start - $from).($isPast ? '' : $event);
            // The end of its line goes with it.
            $from = $isPast ? $end + strspn($contents, "\r\n", $end) : $end;
        }

        return $kept.substr($contents, $from);
    }

    /**
     * @param non-empty-list<VEvent&\Traversable<mixed, mixed>> $events one, with its exceptions if it repeats
     *
     * @return iterable<VEvent&iterable<mixed>>
     */
    private function expand(array $events, \DateTimeImmutable $today, float $deadline): iterable
    {
        if (!self::repeats($events)) {
            yield $events[0];

            return;
        }
        $zone = new \DateTimeZone($this->time->getZoneName());
        $until = $today->modify(self::UNTIL);
        for ($each = new EventIterator($events, null, $zone); $each->valid() && $each->getDtStart() < $until; $each->next()) {
            if (microtime(true) > $deadline) {
                return;
            }
            // Before the day in UTC, so before the day anywhere that matters.
            if ($each->getDtEnd() >= $today->modify('-1 day')) {
                yield $each->getEventObject();
            }
        }
    }

    /** @param VEvent&iterable<mixed> $event */
    private function event(string $uid, VEvent $event, bool $repeats): ?SourceEvent
    {
        $zone = new \DateTimeZone($this->time->getZoneName());
        $start = $event->select('DTSTART')[0] ?? null;
        $from = $start instanceof DateTimeProperty ? $start->getDateTime($zone) : null;
        if (!$start instanceof DateTimeProperty || null === $from || 'CANCELLED' === strtoupper(self::value($event, 'STATUS') ?? '')) {
            return null;
        }
        $isWholeDay = !$start->hasTime();
        $end = $event->select('DTEND')[0] ?? null;
        $duration = self::value($event, 'DURATION');
        $to = $end instanceof DateTimeProperty ? $end->getDateTime($zone) : null;
        $to ??= match (true) {
            null !== $duration => $from->add(DateTimeParser::parseDuration($duration)),
            default => $isWholeDay ? $from->modify('+1 day') : $from,
        };
        $to = max($from, $to);
        if (!$isWholeDay) {
            $from = $from->setTimezone($zone);
            $to = $to->setTimezone($zone);
        }
        $first = SiteTime::day($from->format('Y-m-d'));
        if ($first > $this->time->today()->modify(self::UNTIL)) {
            return null;
        }
        // Whole days end on the day after. So does a long one that ends at midnight.
        $isLong = $isWholeDay || $to > $from->modify('+24 hours');
        $last = $isLong ? max($first, SiteTime::day($to->modify('-1 second')->format('Y-m-d'))) : $first;

        // An event of one that repeats is known by the time at which it would have been.
        $which = '';
        if ($repeats) {
            $original = $event->select('RECURRENCE-ID')[0] ?? $start;
            $original = $original instanceof DateTimeProperty ? $original : $start;
            $which = $original->hasTime()
                ? (string) $original->getDateTime($zone)?->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z')
                : (string) $original->getDateTime($zone)?->format('Ymd');
        }

        return new SourceEvent(
            hash('sha256', $uid."\n".$which),
            hash('sha256', $uid),
            self::line(self::value($event, 'SUMMARY') ?? '', self::LONGEST_TITLE) ?? '',
            self::text(self::value($event, 'LOCATION') ?? ''),
            self::text(self::value($event, 'DESCRIPTION') ?? ''),
            $first,
            $last > $first ? $last : null,
            $isWholeDay ? null : self::time($from),
            $isLong || $to <= $from ? null : self::time($to),
        );
    }

    /** @param non-empty-list<VEvent&\Traversable<mixed, mixed>> $events */
    private static function repeats(array $events): bool
    {
        return \count($events) > 1 || null !== self::value($events[0], 'RRULE') || null !== self::value($events[0], 'RDATE');
    }

    /** @param Component&iterable<mixed> $component */
    private static function value(Component $component, string $name): ?string
    {
        $property = $component->select($name)[0] ?? null;

        return $property instanceof Property ? (string) $property : null;
    }

    private static function time(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable('1970-01-01 '.$moment->format('H:i'), new \DateTimeZone('UTC'));
    }

    private static function line(string $text, int $length): ?string
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', mb_scrub($text)));

        return '' === $line ? null : mb_substr($line, 0, $length);
    }

    /** Google writes descriptions in HTML as soon as somebody makes a word bold. */
    private static function text(string $text): ?string
    {
        $text = mb_scrub(str_replace(["\r\n", "\r", "\0"], ["\n", "\n", ''], $text));
        if (1 === preg_match('~</?(br|p|b|i|u|a|ul|ol|li|div|span|html-blob)\b[^>]*>~i', $text)) {
            $text = (string) preg_replace(['~<li\b[^>]*>~i', '~<br\s*/?>|</(p|div|ul|ol)>~i'], ["\n- ", "\n"], $text);
            $text = html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5);
        }
        $text = trim((string) preg_replace(['/[^\S\n]+/u', "/\n\s*\n\s*/"], [' ', "\n\n"], $text));

        return '' === $text ? null : mb_substr($text, 0, self::LONGEST_TEXT);
    }
}
