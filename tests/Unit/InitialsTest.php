<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class InitialsTest extends TestCase
{
    #[TestWith(['Nina Izmišljena', 'NI'])]
    #[TestWith(['nina', 'N'])]
    #[TestWith(['Žiga  Črt Šimen', 'ŽŠ'])]
    #[TestWith(['Ana-Marija O\'Neill', 'AO'])]
    #[TestWith(['Tone (luč)', 'TL'])]
    #[TestWith(['Ekipa 2', 'E2'])]
    #[TestWith(['...', '?'])]
    #[TestWith(['', '?'])]
    public function testTheyComeFromTheFirstAndTheLastWord(string $name, string $initials): void
    {
        self::assertSame($initials, new User()->setName($name)->getInitials());
    }
}
