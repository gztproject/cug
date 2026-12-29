<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Calendar\SiteTime;
use App\Enum\CalendarProblem;
use App\Incoming\CalendarReader;
use App\Incoming\CalendarUnreadable;
use App\Incoming\SourceEvent;
use App\Tests\Support\FakeCalendars;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** What other calendars write, read on 10 March 2031 in Ljubljana. */
final class CalendarReaderTest extends TestCase
{
    /** @param list<string> $expected */
    #[TestWith(["DTSTART:20310314T183000Z\nDTEND:20310314T210000Z", ['14. 3. 2031 19:30–22:00']])]
    #[TestWith(["DTSTART:20310714T183000Z\nDTEND:20310714T210000Z", ['14. 7. 2031 20:30–23:00']])]
    #[TestWith(["DTSTART;TZID=Europe/London:20310314T183000\nDURATION:PT2H", ['14. 3. 2031 19:30–21:30']])]
    #[TestWith(["DTSTART:20310314T200000\nDTEND:20310315T013000", ['14. 3. 2031 20:00–01:30']])]
    #[TestWith(["DTSTART;VALUE=DATE:20310314\nDTEND;VALUE=DATE:20310315", ['14. 3. 2031']])]
    #[TestWith(['DTSTART;VALUE=DATE:20310314', ['14. 3. 2031']])]
    #[TestWith(["DTSTART;VALUE=DATE:20310314\nDTEND;VALUE=DATE:20310317", ['14. 3. 2031–16. 3. 2031']])]
    #[TestWith(["DTSTART:20310314T080000\nDTEND:20310316T230000", ['14. 3. 2031–16. 3. 2031 08:00']])]
    #[TestWith(['DTSTART:20310314T193000', ['14. 3. 2031 19:30']])]
    #[TestWith(["DTSTART:20310314T193000\nDTEND:20310314T180000", ['14. 3. 2031 19:30']])]
    #[TestWith(["DTSTART:20310314T193000\nSTATUS:CANCELLED", []])]
    #[TestWith(["DTSTART:20310309T193000\nDTEND:20310309T220000", []])]
    #[TestWith(["DTSTART:20200309T193000\nDTEND:20200309T220000", []])]
    #[TestWith(["DTSTART;VALUE=DATE:20310308\nDTEND;VALUE=DATE:20310312", ['8. 3. 2031–11. 3. 2031']])]
    #[TestWith(["DTSTART:20310310T080000\nDTEND:20310310T090000", ['10. 3. 2031 08:00–09:00']])]
    #[TestWith(['DTSTART:20360314T193000', []])]
    #[TestWith(['DTSTART:unsinn', []])]
    public function testWhen(string $lines, array $expected): void
    {
        self::assertSame($expected, array_map(self::when(...), $this->read($lines)));
    }

    public function testOneThatRepeats(): void
    {
        $weekly = "DTSTART;TZID=Europe/Ljubljana:20310303T100000\nDTEND;TZID=Europe/Ljubljana:20310303T110000\nRRULE:FREQ=WEEKLY;COUNT=5\nEXDATE;TZID=Europe/Ljubljana:20310317T100000";
        $moved = "RECURRENCE-ID;TZID=Europe/Ljubljana:20310324T100000\nDTSTART;TZID=Europe/Ljubljana:20310325T120000\nDTEND;TZID=Europe/Ljubljana:20310325T130000";
        $before = $this->read($weekly);
        $after = $this->read($weekly, $moved);

        self::assertSame(['10. 3. 2031 10:00–11:00', '24. 3. 2031 10:00–11:00', '31. 3. 2031 10:00–11:00'], array_map(self::when(...), $before));
        self::assertSame(['10. 3. 2031 10:00–11:00', '25. 3. 2031 12:00–13:00', '31. 3. 2031 10:00–11:00'], array_map(self::when(...), $after));
        self::assertSame(array_column($before, 'key'), array_column($after, 'key'), 'Still the same one after it was moved.');
        self::assertCount(3, array_unique(array_column($after, 'key')));
        self::assertCount(1, array_unique(array_column($after, 'series')));
    }

    public function testAnOldOneThatNeverEnds(): void
    {
        $events = $this->read("DTSTART;VALUE=DATE:19900101\nRRULE:FREQ=DAILY");

        self::assertSame('10. 3. 2031', self::when($events[0]));
        self::assertGreaterThan(500, \count($events));
        self::assertLessThanOrEqual(1000, \count($events));
    }

    public function testTexts(): void
    {
        $events = $this->read("DTSTART:20310314T193000\nSUMMARY:  Hamlet\\, gostovanje \nLOCATION:Kulturni dom\\, Krško\nDESCRIPTION:Zbor <b>ob 15.00</b><br>Vhod &amp\\; rampa<ul><li>kabli</li><li>dim</li></ul>");

        self::assertSame('Hamlet, gostovanje', $events[0]->title);
        self::assertSame('Kulturni dom, Krško', $events[0]->location);
        self::assertSame("Zbor ob 15.00\nVhod & rampa\n- kabli\n- dim", $events[0]->description);
        self::assertSame(['', null, null], [($bare = $this->read('DTSTART:20310314T193000')[0])->title, $bare->location, $bare->description]);
    }

    public function testOneBadEventDoesNotHideTheOthers(): void
    {
        $contents = FakeCalendars::calendar(["UID:a\nDTSTART:20310314T193000\nRRULE:FREQ=NEKAJ", "UID:b\nDTSTART:20310315T193000", 'SUMMARY:Brez vsega'], 'Hamlet 2031');
        $read = $this->reader()->read($contents);

        self::assertSame('Hamlet 2031', $read['name']);
        self::assertSame(['15. 3. 2031 19:30'], array_map(self::when(...), $read['events']));
    }

    #[TestWith(['<!doctype html><title>Prijava</title>'])]
    #[TestWith([''])]
    #[TestWith(["BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Nekdo\r\nEND:VCARD\r\n"])]
    public function testSomethingElse(string $contents): void
    {
        try {
            $this->reader()->read($contents);
            self::fail('It is no calendar.');
        } catch (CalendarUnreadable $unreadable) {
            self::assertSame(CalendarProblem::NotACalendar, $unreadable->problem);
        }
    }

    /** @return list<SourceEvent> */
    private function read(string ...$events): array
    {
        return $this->reader()->read(FakeCalendars::calendar(array_map(static fn (string $lines): string => "UID:isti@example.org\n".$lines, $events)))['events'];
    }

    private function reader(): CalendarReader
    {
        return new CalendarReader(new SiteTime(new MockClock('2031-03-10 12:00:00 Europe/Ljubljana'), 'Europe/Ljubljana'));
    }

    private static function when(SourceEvent $event): string
    {
        return $event->startsOn->format('j. n. Y')
            .(null === $event->endsOn ? '' : '–'.$event->endsOn->format('j. n. Y'))
            .(null === $event->startTime ? '' : ' '.$event->startTime->format('H:i'))
            .(null === $event->endTime ? '' : '–'.$event->endTime->format('H:i'));
    }
}
