<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\CrewRole;
use App\Storage\FileStorage;
use App\Tests\Support\SampleVenueFile;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Symfony\Component\Process\Process;

/** Two phones publish at the same moment. For that, both requests run in processes of their own, on data that is really stored. */
#[SkipDatabaseRollback]
final class SimultaneousPublishTest extends AppTestCase
{
    use AppClientTrait;

    protected function setUp(): void
    {
        parent::setUp();
        // Files of earlier tests are still there, although their rows are gone.
        $this->removeFiles();
    }

    protected function tearDown(): void
    {
        // What the migrations put in has to stay, or later runs miss it.
        $tables = array_diff($this->column("SELECT tablename::text FROM pg_tables WHERE schemaname = 'public'"), ['doctrine_migration_versions', 'oauth2_client', 'installation']);
        $this->db()->executeStatement('TRUNCATE '.implode(', ', $tables));
        $this->removeFiles();
        parent::tearDown();
    }

    public function testOnlyOneOfTwoDifferentFilesBecomesTheNextRevision(): void
    {
        $answers = $this->publishTogether([
            ['file' => SampleVenueFile::json(lastHead: ['address' => 49])],
            ['file' => SampleVenueFile::json(lastHead: ['address' => 65])],
        ]);

        self::assertSame([201, 409], array_column($answers, 'status'));
        self::assertSame(2, $answers[0]['answer']['number'] ?? null);
        // The slower one hears about the faster one.
        self::assertSame($answers[0]['answer'], $answers[1]['answer']['newest'] ?? null);
        self::assertSame(2, $this->rows('patch_revision'));
        self::assertCount(2, iterator_to_array(static::getContainer()->get(FileStorage::class)->keys(), false));
    }

    /** The phone lost patience and sent it again while the first request was still running. */
    public function testARequestAndItsRepetitionMakeOneRevision(): void
    {
        $same = ['file' => SampleVenueFile::json(lastHead: ['address' => 49]), 'headers' => ['HTTP_IDEMPOTENCY_KEY' => 'a1b2']];
        $answers = $this->publishTogether([$same, $same]);

        self::assertSame([200, 201], array_column($answers, 'status'));
        self::assertSame($answers[0]['answer'], $answers[1]['answer']);
        self::assertSame(2, $this->rows('patch_revision'));
    }

    private function removeFiles(): void
    {
        $storage = static::getContainer()->get(FileStorage::class);
        foreach (iterator_to_array($storage->keys(), false) as $key) {
            $storage->remove($key);
        }
    }

    /**
     * @param list<array{file: string, headers?: array<string, string>}> $requests
     *
     * @return list<array{status: int, answer: array<string, mixed>}> by status
     */
    private function publishTogether(array $requests): array
    {
        $editor = $this->user('nina', ['sever' => CrewRole::Editor]);
        $patch = $this->patch($this->venue($editor, 'sever', true), $editor, 'sever', true);
        $token = $this->connect($editor)['access_token'];

        // Nobody gets past this until both are there.
        $this->db()->beginTransaction();
        $this->db()->executeStatement('SELECT id FROM patch WHERE id = :id FOR UPDATE', ['id' => $patch->getId()->toRfc4122()]);
        $processes = [];
        foreach ($requests as $request) {
            $process = new Process([\PHP_BINARY, \dirname(__DIR__).'/Support/send-request.php'], timeout: 30);
            $process->setInput(json_encode([
                'path' => '/api/v1/patches/'.$patch->getId().'/revisions',
                'token' => $token,
                'fields' => ['base_revision' => '1'],
                'file' => SampleVenueFile::upload($request['file'])->getPathname(),
                'headers' => $request['headers'] ?? [],
            ], \JSON_THROW_ON_ERROR));
            $process->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 20;
        do {
            usleep(20_000);
            // Within a transaction, PostgreSQL would go on showing what it saw the first time.
            $this->db()->executeStatement('SELECT pg_stat_clear_snapshot()');
            $waiting = $this->db()->fetchOne("SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'");
        } while (2 !== $waiting && microtime(true) < $deadline);
        $this->db()->commit();

        $answers = [];
        foreach ($processes as $process) {
            $process->wait();
            /** @var array{status: int, answer: array<string, mixed>} $answer */
            $answer = json_decode($process->getOutput(), true) ?? self::fail($process->getErrorOutput().$process->getOutput());
            $answers[] = $answer;
        }
        self::assertSame(2, $waiting, 'Both were waiting at the same time.');
        usort($answers, static fn (array $a, array $b): int => $a['status'] <=> $b['status']);

        return $answers;
    }
}
