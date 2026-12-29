<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Command;

use App\Incoming\CalendarSync;
use App\Push\AnswerNews;
use App\Push\ChangeNews;
use App\Push\IncomingNews;
use App\Push\ReminderNews;
use App\Push\WorkNews;
use App\Repository\AssignmentRepository;
use App\Service\DatabaseUpdate;
use App\Service\TaskWatch;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

/** What has to happen without anybody opening a page. docker/entrypoint.sh runs it every minute. */
#[AsCommand('app:tasks', 'Sends the notifications that are due and reads the shared calendars. The container does this every minute')]
final readonly class TasksCommand
{
    /** Any number, but not that of App\Service\DatabaseUpdate. */
    private const int LOCK = 512_002;

    public function __construct(
        private Connection $connection,
        private DatabaseUpdate $update,
        private WorkNews $workNews,
        private AnswerNews $answerNews,
        private ChangeNews $changeNews,
        private ReminderNews $reminderNews,
        private AssignmentRepository $assignments,
        private CalendarSync $calendars,
        private IncomingNews $incomingNews,
        private TaskWatch $watch,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(): int
    {
        // The site says so already, and it is put right by hand.
        if ($this->update->isPending()) {
            $this->watch->ran();

            return Command::SUCCESS;
        }
        // The one before may take longer than a minute, and there may be two containers.
        if (true !== $this->connection->fetchOne('SELECT pg_try_advisory_lock(?)', [self::LOCK])) {
            return Command::SUCCESS;
        }
        try {
            $worked = true;
            // Reading may take a while, so whoever is waiting for a notification comes first.
            foreach ([$this->assignments->handOver(...), $this->workNews->send(...), $this->answerNews->send(...), $this->changeNews->send(...), $this->reminderNews->send(...), $this->calendars->readDue(...), $this->incomingNews->send(...)] as $task) {
                try {
                    $task();
                } catch (\Throwable $error) {
                    $this->logger->error('A regular task failed: {message}', ['message' => $error->getMessage(), 'exception' => $error]);
                    $worked = false;
                }
            }
            // Not after a failure: one that comes back every minute is as good as tasks that don't run.
            if ($worked) {
                $this->watch->ran();
            }

            return $worked ? Command::SUCCESS : Command::FAILURE;
        } finally {
            $this->connection->executeStatement('SELECT pg_advisory_unlock(?)', [self::LOCK]);
        }
    }
}
