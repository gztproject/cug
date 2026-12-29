<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * When scripts/backup.sh last finished a backup. The script touches a file beside the stored files, as the
 * regular tasks do; the site can't see the backups themselves, and shouldn't.
 *
 * Whoever backs up another way never has this file, so its absence is said and nothing more.
 */
final readonly class BackupWatch
{
    /** A nightly one is the advice. After this many days without, something has probably stopped. */
    public const int OLD_AFTER_DAYS = 8;

    public function __construct(
        #[Autowire('%app.data_dir%/backup-made')]
        private string $file,
        private ClockInterface $clock,
    ) {
    }

    public function lastMade(): ?\DateTimeImmutable
    {
        clearstatcache(true, $this->file);
        $time = @filemtime($this->file);

        return false === $time ? null : new \DateTimeImmutable('@'.$time);
    }

    public function isOld(): bool
    {
        $last = $this->lastMade();

        return null !== $last && $this->clock->now()->getTimestamp() - $last->getTimestamp() > self::OLD_AFTER_DAYS * 86400;
    }
}
