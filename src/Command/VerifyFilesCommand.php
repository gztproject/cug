<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Command;

use App\Storage\FileStorage;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:files:verify', 'Checks that every stored file is there and unchanged, and finds files nothing refers to')]
final readonly class VerifyFilesCommand
{
    /** Every table that refers to a stored file. scripts/backup.sh has them too. */
    private const array TABLES = ['attachment_revision', 'patch_revision', 'app_release'];

    public function __construct(
        private Connection $connection,
        private FileStorage $storage,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Delete files that nothing refers to')] bool $deleteStray = false): int
    {
        $known = [];
        $problems = 0;
        // scripts/restore.sh runs this before the tables are updated, so an older backup may not have all of them.
        $tables = array_filter(self::TABLES, fn (string $table): bool => $this->connection->createSchemaManager()->tableExists($table));
        $rows = $this->connection->iterateAssociative(implode(' UNION ALL ', array_map(static fn (string $table): string => 'SELECT storage_key, sha256, size FROM '.$table, $tables)).' ORDER BY storage_key');
        /** @var array{storage_key: string, sha256: string, size: int} $row */
        foreach ($rows as $row) {
            $known[$row['storage_key']] = true;
            $path = $this->storage->path($row['storage_key']);
            if (!is_file($path)) {
                $io->writeln(\sprintf('<error>missing</error>  %s', $row['storage_key']));
                ++$problems;
            } elseif (filesize($path) !== (int) $row['size'] || hash_file('sha256', $path) !== $row['sha256']) {
                $io->writeln(\sprintf('<error>changed</error>  %s', $row['storage_key']));
                ++$problems;
            }
        }

        $stray = 0;
        foreach ($this->storage->keys() as $key) {
            if (isset($known[$key])) {
                continue;
            }
            ++$stray;
            $io->writeln(\sprintf('<comment>stray</comment>    %s', $key));
            if ($deleteStray) {
                $this->storage->remove($key);
            }
        }

        $io->writeln(\sprintf('%d files checked, %d missing or changed, %d stray%s.', \count($known), $problems, $stray, $deleteStray && $stray > 0 ? ' (deleted)' : ''));

        return 0 === $problems ? Command::SUCCESS : Command::FAILURE;
    }
}
