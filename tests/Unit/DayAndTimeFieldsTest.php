<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Form\DayType;
use App\Form\TimeOfDayType;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Forms;

final class DayAndTimeFieldsTest extends TestCase
{
    #[TestWith(['27. 12. 2026', '2026-12-27'])]
    #[TestWith(['27.12.2026', '2026-12-27'])]
    #[TestWith([" 1.\u{a0}2. 2027. ", '2027-02-01'])]
    #[TestWith(['03.04.2026', '2026-04-03'])]
    #[TestWith(['2026-12-27', '2026-12-27'])]
    #[TestWith(['', null])]
    #[TestWith(['29. 2. 2026', false])]
    #[TestWith(['12/27/2026', false])]
    #[TestWith(['27. 12. 26', false])]
    #[TestWith(['27. 12.', false])]
    #[TestWith(['27. 12. 0026', false])]
    #[TestWith(['jutri', false])]
    public function testDays(string $typed, string|false|null $expected): void
    {
        $field = Forms::createFormFactory()->create(DayType::class)->submit($typed);

        self::assertSame(false !== $expected, $field->isSynchronized());
        self::assertSame($expected ?: null, $field->getData()?->format('Y-m-d'));
        self::assertSame($expected ? '00:00 UTC' : null, $field->getData()?->format('H:i e'));
    }

    #[TestWith(['14:30', '14:30'])]
    #[TestWith(['14.30', '14:30'])]
    #[TestWith(['1430', '14:30'])]
    #[TestWith(['930', '09:30'])]
    #[TestWith(['9', '09:00'])]
    #[TestWith(['00:15', '00:15'])]
    #[TestWith(['', null])]
    #[TestWith(['24:00', false])]
    #[TestWith(['14:60', false])]
    #[TestWith(['2:30 PM', false])]
    public function testTimes(string $typed, string|false|null $expected): void
    {
        $field = Forms::createFormFactory()->create(TimeOfDayType::class)->submit($typed);

        self::assertSame(false !== $expected, $field->isSynchronized());
        self::assertSame($expected ?: null, $field->getData()?->format('H:i'));
        // As Doctrine reads a time, so that both can be compared.
        self::assertSame($expected ? '1970-01-01' : null, $field->getData()?->format('Y-m-d'));
    }

    public function testShowsWhatIsStoredTheSameWayInEveryLanguage(): void
    {
        self::assertSame('5. 1. 2027', Forms::createFormFactory()->create(DayType::class, new \DateTimeImmutable('2027-01-05'))->createView()->vars['value']);
        self::assertSame('08:05', Forms::createFormFactory()->create(TimeOfDayType::class, new \DateTimeImmutable('1970-01-01 08:05'))->createView()->vars['value']);
    }
}
