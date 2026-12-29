<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Crew;
use App\Entity\ExternalCalendar;
use App\Enum\CalendarProblem;
use App\Incoming\CalendarAddress;
use App\Incoming\CalendarUnreadable;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CalendarAddressTest extends TestCase
{
    private const string GOOGLE = 'https://calendar.google.com/calendar/ical/abc%40group.calendar.google.com/public/basic.ics';
    private const string NEXTCLOUD = 'https://oblak.example.org/remote.php/dav/public-calendars/AbC123?export';

    #[TestWith([' https://example.org/a.ics ', 'https://example.org/a.ics'])]
    #[TestWith(['webcal://example.org/a.ics?x=1', 'https://example.org/a.ics?x=1'])]
    #[TestWith(['https://calendar.google.com/calendar/ical/abc%40group.calendar.google.com/private-0123/basic.ics', 'https://calendar.google.com/calendar/ical/abc%40group.calendar.google.com/private-0123/basic.ics'])]
    #[TestWith(['https://calendar.google.com/calendar/u/0?cid=YWJjQGdyb3VwLmNhbGVuZGFyLmdvb2dsZS5jb20', self::GOOGLE])]
    #[TestWith(['https://calendar.google.com/calendar/embed?src=abc%40group.calendar.google.com&ctz=Europe%2FLjubljana', self::GOOGLE])]
    #[TestWith(['https://oblak.example.org/index.php/apps/calendar/p/AbC123', self::NEXTCLOUD])]
    #[TestWith(['https://oblak.example.org/apps/calendar/p/AbC123/Gostovanja', self::NEXTCLOUD])]
    #[TestWith(['https://example.org/oblak/apps/calendar/embed/AbC123', 'https://example.org/oblak/remote.php/dav/public-calendars/AbC123?export'])]
    public function testWhatPeopleCopy(string $typed, string $address): void
    {
        self::assertSame($address, $this->address()->read($typed));
    }

    #[TestWith(['Koledar', CalendarProblem::NotAnAddress])]
    #[TestWith(['ftp://example.org/a.ics', CalendarProblem::NotAnAddress])]
    #[TestWith(['file:///etc/passwd', CalendarProblem::NotAnAddress])]
    #[TestWith(['https://nekdo:geslo@example.org/a.ics', CalendarProblem::NotAnAddress])]
    #[TestWith(["https://example.org/a.ics\nHost: x", CalendarProblem::NotAnAddress])]
    #[TestWith(['https://calendar.google.com/calendar/u/0/r/settings', CalendarProblem::NotShared])]
    #[TestWith(['https://cug.example.org/calendar/feed/abc.ics', CalendarProblem::Own])]
    public function testWhatIsNoCalendar(string $typed, CalendarProblem $problem): void
    {
        try {
            $this->address()->read($typed);
            self::fail('It should not take that.');
        } catch (CalendarUnreadable $unreadable) {
            self::assertSame($problem, $unreadable->problem);
        }
    }

    public function testItIsStoredEncrypted(): void
    {
        $calendar = new ExternalCalendar(new Crew(), new \DateTimeImmutable());
        $secret = 'https://example.org/private-0123/basic.ics';
        $this->address()->put($calendar, $secret, new \DateTimeImmutable());

        self::assertSame('example.org', $calendar->getHost());
        self::assertStringNotContainsString('private', $calendar->getSealedAddress().base64_decode($calendar->getSealedAddress(), true));
        self::assertSame($secret, $this->address()->of($calendar));
        self::assertNotSame($this->address()->hash($secret), $this->address('drug ključ')->hash($secret));

        $this->expectExceptionObject(new CalendarUnreadable(CalendarProblem::AddressLost));
        $this->address('drug ključ')->of($calendar);
    }

    private function address(string $secret = 'ključ'): CalendarAddress
    {
        return new CalendarAddress($secret, 'https://cug.example.org');
    }
}
