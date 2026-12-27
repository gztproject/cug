<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Storage;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Turns HEIC and HEIF photos, as iPhones save them, into JPEG, which every browser shows.
 * GD can't read them. heif-dec from libheif can, and runs as a program of its own: a harmful
 * file can then neither crash the site nor read its passwords, and only gets so much memory and time.
 */
final readonly class HeifDecoder
{
    private const int SECONDS = 25;

    public function __construct(
        private Filesystem $filesystem = new Filesystem(),
        private LoggerInterface $logger = new NullLogger(),
        private string $program = '/usr/bin/heif-dec',
    ) {
    }

    public static function reads(string $mimeType): bool
    {
        return \in_array($mimeType, ['image/heic', 'image/heif'], true);
    }

    /** The JPEG is upright, and keeps the colour profile and what the camera noted. */
    public function toJpeg(string $source, string $target): bool
    {
        // Waiting for the program counts as running time here, so start again for each photo.
        set_time_limit((int) \ini_get('max_execution_time'));
        $directory = $target.'.'.bin2hex(random_bytes(6));
        $this->filesystem->mkdir($directory, 0o750);

        try {
            $process = new Process([
                '/usr/bin/env', '-i', 'LC_ALL=C',
                '/usr/bin/prlimit', '--as=2000000000', '--cpu=60', '--fsize=200000000', '--core=0', '--',
                $this->program, '--quiet', '--quality', '90', '--output', $directory.'/photo.jpg', $source,
            ], $directory, timeout: self::SECONDS);
            $process->run();
            // A file with several photos gives photo-1.jpg, photo-2.jpg and so on.
            $photo = array_find([$directory.'/photo.jpg', $directory.'/photo-1.jpg'], static fn (string $path): bool => is_file($path));
            if (!$process->isSuccessful() || null === $photo) {
                $this->logger->warning('A HEIC photo could not be decoded, so it has no preview.', ['exit_code' => $process->getExitCode(), 'reason' => mb_substr(strtok($process->getErrorOutput(), "\n") ?: '', 0, 200)]);

                return false;
            }
            $this->filesystem->chmod($photo, 0o640);
            $this->filesystem->rename($photo, $target, true);

            return true;
        } catch (ProcessTimedOutException) {
            $this->logger->warning('A HEIC photo took too long to decode, so it has no preview.');

            return false;
        } finally {
            $this->filesystem->remove($directory);
        }
    }
}
