<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Tells when the regular tasks have stopped. Nothing else would: notifications and shared calendars
 * just don't come any more, and every page looks as it always does.
 *
 * The time of the last run is that of a file beside the stored files. Every container of one
 * installation sees the same one, and the tasks have to run in only one of them.
 */
final readonly class TaskWatch
{
    /** They come every minute and are stopped after ten, see docker/entrypoint.sh. Later than this, something is wrong. */
    private const int LATE_AFTER = 900;

    public function __construct(
        #[Autowire('%app.data_dir%/tasks-ran')]
        private string $file,
        // docker/entrypoint.sh says so where it starts them. In development and for a single command nothing does.
        #[Autowire('%env(bool:TASKS_LOOP)%')]
        private bool $isExpected,
        private ClockInterface $clock,
    ) {
    }

    public function ran(): void
    {
        touch($this->file, $this->clock->now()->getTimestamp());
    }

    public function lastRan(): ?\DateTimeImmutable
    {
        clearstatcache(true, $this->file);
        $time = @filemtime($this->file);

        return false === $time ? null : new \DateTimeImmutable('@'.$time);
    }

    public function isLate(): bool
    {
        if (!$this->isExpected) {
            return false;
        }
        $last = $this->lastRan();

        return null === $last || $this->clock->now()->getTimestamp() - $last->getTimestamp() > self::LATE_AFTER;
    }
}
