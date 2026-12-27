<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Command;

use App\Service\DatabaseUpdate;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ConnectionException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** docker/entrypoint.sh runs this before the site starts. */
#[AsCommand(self::NAME, 'Updates the tables to this version of CUG. The container does it whenever it starts')]
final readonly class UpdateDatabaseCommand
{
    public const string NAME = 'app:database:update';

    /** After the whole machine restarts, the app may be faster than the database. */
    private const int WAIT_SECONDS = 60;

    public function __construct(
        private DatabaseUpdate $update,
        private Connection $connection,
    ) {
    }

    public function __invoke(OutputInterface $output): int
    {
        try {
            $this->waitForDatabase($output);
            $steps = $this->update->run();
            $newer = $this->update->isDatabaseNewer();
        } catch (\Throwable $e) {
            // Only the first line: PostgreSQL puts the values of a row in the next ones, and this ends up in the log.
            $output->writeln([
                'The database could not be updated. Nothing in it was changed, so the previous version of CUG still works with it.',
                '  '.strtok($e->getMessage(), "\n"),
                'The site shows a notice until this succeeds: docker compose exec app php bin/console '.self::NAME,
            ], OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        $output->writeln(0 === $steps ? 'The database is up to date.' : \sprintf('The database was updated, %d %s.', $steps, 1 === $steps ? 'step' : 'steps'));
        if ($newer) {
            $output->writeln('It was made by a newer version of CUG than this one, so some things may not work. To go back, restore the backup from before the update.');
        }

        return Command::SUCCESS;
    }

    private function waitForDatabase(OutputInterface $output): void
    {
        for ($second = 0; true; ++$second) {
            try {
                $this->connection->executeQuery('SELECT 1');

                return;
            } catch (ConnectionException $e) {
                if (self::WAIT_SECONDS === $second) {
                    throw $e;
                }
                if (0 === $second) {
                    $output->writeln('Waiting for the database...');
                }
                sleep(1);
            }
        }
    }
}
