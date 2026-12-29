<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Service\TaskWatch;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class TaskWatchTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/cug-tasks-ran-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testTasksThatHaveStoppedAreLate(): void
    {
        $clock = new MockClock('2031-03-10 12:00:00 UTC');
        $watch = new TaskWatch($this->file, true, $clock);
        self::assertNull($watch->lastRan());
        self::assertTrue($watch->isLate(), 'They have never run.');

        $watch->ran();
        self::assertSame('2031-03-10 12:00:00', $watch->lastRan()?->format('Y-m-d H:i:s'));
        self::assertFalse($watch->isLate());

        // One run may take ten minutes before it is stopped, and the next comes a minute later.
        $clock->modify('+15 minutes');
        self::assertFalse($watch->isLate());
        $clock->modify('+1 second');
        self::assertTrue($watch->isLate());

        $watch->ran();
        self::assertFalse($watch->isLate());
    }

    /** In development nothing runs them by itself, see docker/entrypoint.sh. */
    public function testWhereNothingRunsThemNobodyExpectsThem(): void
    {
        self::assertFalse(new TaskWatch($this->file, false, new MockClock())->isLate());
    }
}
