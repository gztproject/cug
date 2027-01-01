<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Incoming;

use App\Entity\IncomingEvent;
use App\Entity\Performance;
use App\Entity\Show;
use App\Entity\Space;
use App\Entity\Venue;
use App\Exchange\SimilarVenues;

/** What a crew has already, to compare its incoming events with. */
final class CrewKnowledge
{
    /** The beginnings of words are enough: "Dom kulture" and "Kulturni dom" are the same house. */
    private const int WORD = 5;
    /** They say what kind of event it is, not which show. In the form of SimilarVenues::plain(). */
    private const array ORDINARY = ['predstava', 'predstave', 'gostovanje', 'premiera', 'ponovitev', 'izvedba', 'nastop', 'v', 'na', 'show', 'performance', 'premiere', 'tour', 'in', 'at', 'the'];

    /** @var list<array{venue: Venue, words: list<string>, town: ?string}> */
    private array $venues = [];
    /** @var list<string> */
    private array $towns = [];
    /** @var array<string, Space> by the location that it was confirmed for */
    private array $spaceOf = [];
    /** @var array<string, Show> by the title that it was confirmed for */
    private array $showOf = [];
    /** @var array<string, bool> whether what was confirmed for a title happens only once, and so has no show */
    private array $isOneOff = [];
    /** @var array<string, array<string, true>> the performances that a calendar already has an event for, by the id of the calendar */
    private array $taken = [];

    /**
     * @param list<Show>          $shows        of the crew, without what happens only once
     * @param list<Venue>         $venues       that everybody in the crew can see
     * @param list<Performance>   $performances of the crew, from today on
     * @param list<IncomingEvent> $confirmed    the latest decision first
     */
    public function __construct(private readonly array $shows, array $venues, private readonly array $performances, array $confirmed)
    {
        foreach ($venues as $venue) {
            $town = null === $venue->getCity() ? null : SimilarVenues::plain($venue->getCity());
            $this->venues[] = ['venue' => $venue, 'words' => self::words($venue->getName(), $town), 'town' => $town];
            if (null !== $venue->getCity() && !\in_array($venue->getCity(), $this->towns, true)) {
                $this->towns[] = $venue->getCity();
            }
        }
        foreach ($confirmed as $event) {
            $performance = $event->getPerformance();
            $space = $performance?->getSpace();
            if (null === $performance) {
                continue;
            }
            $this->taken[$event->getCalendar()->getId()->toRfc4122()][$performance->getId()->toRfc4122()] = true;
            $location = SimilarVenues::plain($event->getConfirmed('location') ?? '');
            if ('' !== $location && null !== $space && !$space->isArchived() && \in_array($space->getVenue(), $venues, true)) {
                $this->spaceOf[$location] ??= $space;
            }
            $title = SimilarVenues::plain($event->getConfirmed('title') ?? '');
            $this->isOneOff[$title] ??= $performance->getShow()->isOneOff();
            if (\in_array($performance->getShow(), $shows, true)) {
                $this->showOf[$title] ??= $performance->getShow();
            }
        }
    }

    public function propose(IncomingEvent $event): Proposal
    {
        $place = LocationText::read($event->getLocation() ?? '', $this->towns);
        [$space, $isGuess, $nearby] = $this->findSpace($event, $place);
        $town = $place->city ?? (null === $event->getLocation() ? LocationText::knownTown($event->getTitle(), $this->towns, whole: false) : null);

        [$show, $newShow] = $this->findShow($event, $place, $space);
        $newVenue = null === $space && null !== $place->name ? new NewVenue(mb_substr($place->name, 0, 160), self::cut($place->address, 255), $place->postalCode, self::cut($place->city, 120), $place->country) : null;

        // The calendar of a show is about that show, even before it is known here.
        $performance = null === $show && $event->getCalendar()->isOfOneShow() ? null : $this->findPerformance($event, $show, $newShow, $space);

        return new Proposal($show ?? $performance?->getShow(), $newShow, $space, $isGuess, $town, $nearby, $newVenue, $performance, null === $show && null === $performance && $this->happensOnce($event));
    }

    /** @return array{?Space, bool, list<Space>} which one, whether that is only a guess, and what else there is in that town */
    private function findSpace(IncomingEvent $event, LocationText $place): array
    {
        $location = SimilarVenues::plain($event->getLocation() ?? '');
        if (isset($this->spaceOf[$location])) {
            return [$this->spaceOf[$location], false, []];
        }
        if ('' === $location) {
            // The title may name one: "Hamlet, Kulturni dom Krško".
            $title = ' '.SimilarVenues::plain($event->getTitle()).' ';
            $named = array_values(array_filter($this->venues, static fn (array $known): bool => str_contains($title, ' '.SimilarVenues::plain($known['venue']->getName()).' ')
                && (null === $known['town'] || \count($known['words']) > 1 || str_contains($title, ' '.$known['town'].' '))));
            if (1 === \count($named)) {
                return [$this->spaceIn($named[0]['venue'], $title), false, []];
            }
            $town = LocationText::knownTown($event->getTitle(), $this->towns, whole: false);

            return $this->onlyOneIn($town);
        }

        $town = null === $place->city ? null : SimilarVenues::plain($place->city);
        $words = null === $place->name ? [] : self::words($place->name, $town);
        if ([] === $words) {
            return $this->onlyOneIn($place->city);
        }
        $same = $alike = $nearby = [];
        foreach ($this->venues as $known) {
            $isThere = null !== $town && $town === $known['town'];
            if ($isThere) {
                array_push($nearby, ...$known['venue']->getActiveSpaces());
            }
            if (null !== $town && null !== $known['town'] && !$isThere) {
                continue;
            }
            $common = \count(array_intersect($words, $known['words']));
            if ($common === \count($words) && $common === \count($known['words'])) {
                $same[] = $known['venue'];
            } elseif ($isThere && $common > 0 && $common === min(\count($words), \count($known['words']))) {
                $alike[] = $known['venue'];
            }
        }
        $found = [] === $same ? $alike : $same;

        return 1 === \count($found) ? [$this->spaceIn($found[0], $location), false, $nearby] : [null, false, $nearby];
    }

    /** @return array{?Space, bool, list<Space>} */
    private function onlyOneIn(?string $town): array
    {
        $town = null === $town ? null : SimilarVenues::plain($town);
        $spaces = [];
        foreach ($this->venues as $known) {
            if (null !== $town && $town === $known['town']) {
                array_push($spaces, ...$known['venue']->getActiveSpaces());
            }
        }

        return [1 === \count($spaces) ? $spaces[0] : null, true, $spaces];
    }

    /** The one that is named, or the first. */
    private function spaceIn(Venue $venue, string $text): ?Space
    {
        $spaces = $venue->getActiveSpaces();

        return array_find($spaces, static fn (Space $space): bool => str_contains(' '.$text.' ', ' '.SimilarVenues::plain($space->getName()).' ')) ?? $spaces[0] ?? null;
    }

    /** @return array{?Show, string} a known one, or what a new one would be called */
    private function findShow(IncomingEvent $event, LocationText $place, ?Space $space): array
    {
        $calendar = $event->getCalendar();
        if ($calendar->isOfOneShow()) {
            $show = $calendar->getShow();

            return [null !== $show && \in_array($show, $this->shows, true) ? $show : $this->showCalled($calendar->getName()), $calendar->getName()];
        }
        $new = $this->withoutPlace($event->getTitle(), $place, $space);

        return [$this->happensOnce($event) ? null : $this->showOf[SimilarVenues::plain($event->getTitle())] ?? $this->showCalled($event->getTitle()), mb_substr($new, 0, 160)];
    }

    /** Somebody said so about the last one with this title: the choir that sings here every year. */
    private function happensOnce(IncomingEvent $event): bool
    {
        return !$event->getCalendar()->isOfOneShow() && ($this->isOneOff[SimilarVenues::plain($event->getTitle())] ?? false);
    }

    /** The one whose title is in this text, the longest if there are several. */
    private function showCalled(string $text): ?Show
    {
        $text = SimilarVenues::plain($text);
        $found = null;
        $longest = 0;
        foreach ($this->shows as $show) {
            $title = SimilarVenues::plain($show->getTitle());
            $isIn = $text === $title || (mb_strlen($title) > 2 && str_contains(' '.$text.' ', ' '.$title.' '));
            if ('' !== $title && $isIn && mb_strlen($title) > $longest) {
                [$found, $longest] = [$show, mb_strlen($title)];
            }
        }
        if (null !== $found || mb_strlen($text) < 4) {
            return $found;
        }
        // Calendars shorten: "Hamlet" for "Hamlet, princ danski".
        $longer = array_values(array_filter($this->shows, static fn (Show $show): bool => str_starts_with(SimilarVenues::plain($show->getTitle()).' ', $text.' ')));

        return 1 === \count($longer) ? $longer[0] : null;
    }

    /** "Hamlet – gostovanje Krško" without what the location says already. */
    private function withoutPlace(string $title, LocationText $place, ?Space $space): string
    {
        $words = explode(' ', SimilarVenues::plain(implode(' ', [$place->name, $place->city, $space?->getVenue()->getName(), $space?->getVenue()->getCity(), LocationText::knownTown($title, $this->towns, whole: false)])));
        $kept = $said = [];
        foreach (preg_split('~\s+[-–—|@/]+\s+|[,:;]\s+|\s*[()\[\]]\s*~u', $title) ?: [] as $part) {
            $plain = SimilarVenues::plain($part);
            if ('' === $plain) {
                continue;
            }
            if ([] === array_diff(explode(' ', $plain), $words, self::ORDINARY)) {
                $said[] = $part;
            } else {
                $kept[] = trim($part);
            }
        }

        return [] === $said || [] === $kept ? $title : implode(', ', $kept);
    }

    /**
     * One that somebody has entered already, so that it doesn't get in twice. A show may play twice a day.
     *
     * @param ?Show  $show  the one that it is about. Without one, only what happens once is looked at
     * @param string $title what such an event would be called
     */
    private function findPerformance(IncomingEvent $event, ?Show $show, string $title, ?Space $space): ?Performance
    {
        $titles = [SimilarVenues::plain($title), SimilarVenues::plain($event->getTitle())];
        $taken = $this->taken[$event->getCalendar()->getId()->toRfc4122()] ?? [];
        foreach ($this->performances as $performance) {
            $time = $event->getCalendar()->isStartsWithCall() ? $performance->getCallTime() : $performance->getStartTime();
            $isIt = null === $show
                ? $performance->getShow()->isOneOff() && \in_array(SimilarVenues::plain($performance->getShow()->getTitle()), $titles, true)
                : $performance->getShow() === $show;
            if ($isIt
                && $performance->getStartsOn()?->format('Y-m-d') === $event->getStartsOn()->format('Y-m-d')
                && (null === $space || $performance->getVenue() === $space->getVenue())
                && (null === $time || null === $event->getStartTime() || $time->format('H:i') === $event->getStartTime()->format('H:i'))
                && !isset($taken[$performance->getId()->toRfc4122()])) {
                return $performance;
            }
        }

        return null;
    }

    /** @return list<string> of a name, without the town, unless that is all there is */
    private static function words(string $name, ?string $town): array
    {
        $words = array_values(array_filter(explode(' ', SimilarVenues::plain($name)), static fn (string $word): bool => '' !== $word));
        $rest = array_diff($words, explode(' ', $town ?? '')) ?: $words;

        return array_values(array_unique(array_map(static fn (string $word): string => mb_substr($word, 0, self::WORD), $rest)));
    }

    private static function cut(?string $text, int $length): ?string
    {
        return null === $text ? null : mb_substr($text, 0, $length);
    }
}
