<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ExternalCalendarRepository;
use App\Security\AdminView;
use App\Security\LocalLoginGuard;
use App\Security\Oidc\OidcSettings;
use App\Service\BackupWatch;
use App\Service\TaskWatch;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * What whoever looks after the server would otherwise only learn when something is missing: whether the
 * regular tasks run, when the last backup was made, how much room is left and which shared calendars fail.
 */
final class StatusController extends AppController
{
    #[Route('/admin/status', name: 'app_admin_status', methods: ['GET'])]
    #[IsGranted(AdminView::ATTRIBUTE)]
    public function __invoke(
        TaskWatch $tasks,
        BackupWatch $backups,
        Connection $database,
        ExternalCalendarRepository $calendars,
        OidcSettings $oidc,
        LocalLoginGuard $localLogin,
        #[Autowire('%app.data_dir%')] string $dataDir,
        #[Autowire('%env(int:MAX_UPLOAD_MB)%')] int $maxUploadMb,
        #[Autowire('%env(bool:TASKS_LOOP)%')] bool $tasksRunHere,
    ): Response {
        $free = @disk_free_space($dataDir);
        $total = @disk_total_space($dataDir);
        /** @var array{files: int|string, bytes: int|string, database: int|string, version: string} $stored */
        $stored = $database->fetchAssociative(<<<'SQL'
            SELECT sum(files) AS files, sum(bytes) AS bytes, pg_database_size(current_database()) AS database, current_setting('server_version') AS version
            FROM (
                SELECT count(*) AS files, coalesce(sum(size), 0) AS bytes FROM attachment_revision
                UNION ALL SELECT count(*), coalesce(sum(size), 0) FROM patch_revision
                UNION ALL SELECT count(*), coalesce(sum(size), 0) FROM app_release
            ) AS stored
            SQL);

        return $this->render('admin/status.html.twig', [
            'tasks' => $tasks,
            'tasks_run_here' => $tasksRunHere,
            'backup' => $backups,
            'backup_days' => BackupWatch::OLD_AFTER_DAYS,
            'free' => false === $free ? null : (int) $free,
            'total' => false === $total ? null : (int) $total,
            // Room for two of the largest files, and never less than a gigabyte.
            'tight' => false !== $free && $free < max(1024 ** 3, 2 * $maxUploadMb * 1024 ** 2),
            'files' => (int) $stored['files'],
            'bytes' => (int) $stored['bytes'],
            'database' => (int) $stored['database'],
            'versions' => ['PHP' => \PHP_VERSION, 'PostgreSQL' => explode(' ', $stored['version'])[0]],
            'failing' => $calendars->findFailing(),
            'oidc' => $oidc,
            'local_login' => $localLogin->isEnabled(),
        ]);
    }
}
