<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Rig;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Reads MVR files, the only uploads that are ever unpacked.
 *
 * They are ZIP files full of XML and models from anyone. So bin/read-mvr.php does it in a process
 * of its own, which the kernel locks in: it sees its program, PHP's libraries and this one file,
 * it can't write anything, can't open a connection, and gets only so much time and memory. A
 * server whose kernel can't do that shows no rigs, and the files stay downloads.
 */
final readonly class RigReader
{
    public const string EXTENSION = 'mvr';

    /** Goes into the name of what is kept, so that a better reader looks at the file again. */
    private const int VERSION = 1;
    private const int SECONDS = 20;
    private const int KEPT = 30 * 86400;

    public function __construct(
        private CacheInterface $cache,
        private LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDirectory,
    ) {
    }

    /** @throws InvalidRig */
    public function read(string $path, string $sha256): Rig
    {
        $found = $this->cache->get('rig-'.self::VERSION.'-'.$sha256, function (ItemInterface $item) use ($path): array {
            $found = $this->unpack($path);
            // A server that was too busy, or that has been set up better since, deserves another try.
            $item->expiresAfter('rig.refused.failed' === ($found['refused'] ?? null) ? 60 : self::KEPT);

            return $found;
        });
        if (\is_string($found['refused'] ?? null)) {
            throw new InvalidRig($found['refused']);
        }

        return $this->rig($found);
    }

    /** @return list<string> */
    public function command(string $path): array
    {
        $rules = [];
        foreach (['read-file,read-dir,execute:/usr', 'read-file:'.$this->projectDirectory.'/bin/read-mvr.php', 'read-file:'.$this->projectDirectory.'/src/Rig/Sealed', 'read-file:'.$path] as $rule) {
            array_push($rules, '--landlock-rule', 'path-beneath:'.$rule);
        }

        return [
            '/usr/bin/env', '-i', 'LC_ALL=C',
            '/usr/bin/prlimit', '--as=1500000000', '--cpu='.self::SECONDS, '--fsize=0', '--core=0', '--nofile=32', '--',
            '/usr/bin/setpriv', '--no-new-privs', '--landlock-access', 'fs', ...$rules, '--seccomp-filter', '/dev/stdin', '--',
            '/usr/local/bin/php', '-n', '-d', 'memory_limit=768M', '-d', 'allow_url_fopen=0', '-d', 'display_errors=stderr',
            $this->projectDirectory.'/bin/read-mvr.php', $path,
        ];
    }

    /**
     * A filter for the kernel, as setpriv takes it: opening a socket fails, all else is allowed.
     * io_uring is refused too, because it is another way to a socket.
     */
    public static function withoutNetwork(): string
    {
        $load = static fn (int $offset): string => pack('vCCV', 0x20, 0, 0, $offset);
        $jump = static fn (int $test, int $value, int $yes, int $no): string => pack('vCCV', $test, $yes, $no, $value);
        $end = static fn (int $answer): string => pack('vCCV', 0x06, 0, 0, $answer);
        $equal = 0x15;
        $atLeast = 0x35;

        return implode('', [
            $load(4),                             // 0: the processor
            $jump($equal, 0xC000003E, 2, 0),      // 1: x86-64, go to 4
            $jump($equal, 0xC00000B7, 4, 0),      // 2: ARM64, go to 7
            $end(0x00050001),                     // 3: another one, refuse everything
            $load(0),                             // 4: the number of the call
            $jump($atLeast, 0x40000000, 5, 0),    // 5: the same calls in another numbering, go to 11
            $jump($equal, 41, 4, 2),              // 6: socket on x86-64, go to 11, or on to 9
            $load(0),                             // 7
            $jump($equal, 198, 2, 0),             // 8: socket on ARM64, go to 11
            $jump($equal, 425, 1, 0),             // 9: io_uring, go to 11
            $end(0x7FFF0000),                     // 10: allow
            $end(0x00050001),                     // 11: refuse, "not permitted"
        ]);
    }

    /** @return array<array-key, mixed> */
    private function unpack(string $path): array
    {
        // Waiting for the process counts as running time here.
        set_time_limit((int) \ini_get('max_execution_time'));
        $process = new Process($this->command((string) realpath($path)), '/', input: self::withoutNetwork(), timeout: self::SECONDS + 5);
        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->logger->warning('An MVR file took too long to read, so it is not shown.');

            return ['refused' => 'rig.refused.too_large'];
        }
        $found = $process->isSuccessful() ? json_decode($process->getOutput(), true) : null;
        if (!\is_array($found)) {
            $this->logger->warning('An MVR file could not be read safely, so it is not shown. This needs a Linux kernel with Landlock, version 6.2 or newer.', ['exit_code' => $process->getExitCode(), 'reason' => mb_substr(strtok($process->getErrorOutput(), "\n") ?: '', 0, 200)]);

            return ['refused' => 'rig.refused.failed'];
        }
        if (isset($found['refused'])) {
            return ['refused' => 'too_large' === $found['refused'] ? 'rig.refused.too_large' : 'rig.refused.not_a_rig'];
        }

        return $found;
    }

    /**
     * What comes from the locked process is checked like anything else that comes from a file.
     *
     * @param array<array-key, mixed> $found
     */
    private function rig(array $found): Rig
    {
        $fixtures = [];
        foreach (self::items($found, 'fixtures') as $item) {
            $at = self::numbers($item['at'] ?? null, 3) ?? [0, 0, 0];
            $beam = self::numbers($item['beam'] ?? null, 3) ?? [0, 0, -1];
            $addresses = [];
            foreach (\is_array($item['addresses'] ?? null) ? $item['addresses'] : [] as $address) {
                $pair = self::numbers($address, 2);
                if (null !== $pair) {
                    $addresses[] = [(int) $pair[0], (int) $pair[1]];
                }
            }
            $fixtures[] = new RigFixture(\count($fixtures) + 1, self::text($item, 'id'), self::text($item, 'name'), self::text($item, 'type'), self::text($item, 'mode'), self::text($item, 'layer'), self::text($item, 'position'), [(int) $at[0], (int) $at[1], (int) $at[2]], [(float) $beam[0], (float) $beam[1], (float) $beam[2]], $addresses);
        }
        $shapes = [];
        foreach (self::items($found, 'shapes') as $item) {
            $corners = [];
            foreach (\is_array($item['corners'] ?? null) ? $item['corners'] : [] as $corner) {
                $place = self::numbers($corner, 3);
                if (null !== $place) {
                    $corners[] = [(int) $place[0], (int) $place[1], (int) $place[2]];
                }
            }
            if (8 === \count($corners)) {
                $shapes[] = new RigShape(self::text($item, 'kind'), self::text($item, 'name'), self::text($item, 'layer'), $corners);
            }
        }

        return new Rig(self::text($found, 'version'), self::text($found, 'provider'), $fixtures, $shapes, \is_int($found['without_box'] ?? null) ? $found['without_box'] : 0);
    }

    /**
     * @param array<array-key, mixed> $found
     *
     * @return list<array<array-key, mixed>>
     */
    private static function items(array $found, string $key): array
    {
        return \is_array($found[$key] ?? null) ? array_values(array_filter($found[$key], \is_array(...))) : [];
    }

    /** @param array<array-key, mixed> $item */
    private static function text(array $item, string $key): string
    {
        return \is_string($item[$key] ?? null) ? $item[$key] : '';
    }

    /** @return ?list<int|float> */
    private static function numbers(mixed $values, int $count): ?array
    {
        $numbers = \is_array($values) ? array_values(array_filter($values, static fn (mixed $value): bool => \is_int($value) || \is_float($value))) : [];

        return $count === \count($numbers) ? $numbers : null;
    }
}
