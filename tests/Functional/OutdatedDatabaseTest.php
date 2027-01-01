<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\CrewRole;
use App\Service\DatabaseUpdate;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A new version of CUG on the tables of an older one.
 *
 * A transaction is of no use any more after a failed query, so these tests change the tables for real, and put them back.
 */
#[SkipDatabaseRollback]
final class OutdatedDatabaseTest extends AppTestCase
{
    use AppClientTrait;

    /**
     * The calendar and the import of venues, as when 0.1.0-beta.4 met the tables of beta.3. And notifications
     * and answers, which add to a table of the calendar, and what Claude hands in, which adds to one of the import.
     */
    private const array STEPS = ['DoctrineMigrations\Version20261227203936', 'DoctrineMigrations\Version20261227211500', 'DoctrineMigrations\Version20261229100000', 'DoctrineMigrations\Version20261229140000', 'DoctrineMigrations\Version20261229150000', 'DoctrineMigrations\Version20270101150000'];

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        static::getContainer()->get('cache.app')->clear();
        $this->ana = $this->user('ana', ['sever' => CrewRole::Editor]);
        $this->venue($this->ana, 'sever', true);
    }

    protected function tearDown(): void
    {
        $this->restartWith([]);
        $update = static::getContainer()->get(DatabaseUpdate::class);
        if ($update->isPending()) {
            $this->db()->executeStatement('DROP TABLE IF EXISTS venue_link');
            $update->run();
        }
        $this->removeStoredRows();
        parent::tearDown();
    }

    public function testPagesSayWhatToDo(): void
    {
        $this->goBack();
        $page = $this->get('/');

        self::assertResponseStatusCodeSame(503);
        self::assertSame('Bazo je treba posodobiti', $page->filter('h1')->text());
        self::assertSame('docker compose exec app php bin/console app:database:update', $page->filter('pre')->text());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->client->getCookieJar()->set(new Cookie('language', 'en'));
        self::assertSame('The database needs an update', $this->get('/')->filter('h1')->text());
    }

    public function testAppsAndTheHealthCheckHearAboutIt(): void
    {
        $token = $this->connect($this->ana)['access_token'];
        $this->goBack();

        $this->client->request('GET', '/api/v1/venues', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseStatusCodeSame(503);
        self::assertResponseHeaderSame('Content-Type', 'application/problem+json');

        $this->get('/healthz');
        self::assertResponseStatusCodeSame(503);
        self::assertSame("database outdated\n", $this->client->getResponse()->getContent());
    }

    public function testUpdateKeepsEverythingAndBringsThePagesBack(): void
    {
        $this->goBack();
        $command = $this->update();

        self::assertSame("The database was updated, 6 steps.\n", $command->getDisplay(true));
        self::assertSame(0, $command->getStatusCode());
        self::assertStringContainsString('Gledališče Primer', $this->get('/venues')->text());
        self::assertResponseIsSuccessful();
        $this->get('/healthz');
        self::assertResponseIsSuccessful();

        self::assertSame("The database is up to date.\n", $this->update()->getDisplay(true));
    }

    public function testFailedUpdateChangesNothing(): void
    {
        $this->goBack();
        // The first step works, but the second can't make this table.
        $this->db()->executeStatement('CREATE TABLE venue_link (id INT)');
        $command = $this->update();

        self::assertSame(1, $command->getStatusCode());
        self::assertStringContainsString('Nothing in it was changed', $command->getDisplay());
        self::assertStringContainsString('relation "venue_link" already exists', $command->getDisplay());
        self::assertSame([], $this->column("SELECT column_name::text FROM information_schema.columns WHERE table_name = 'crew' AND column_name = 'calendar_enabled'"), 'The first step was undone too.');
        $this->get('/');
        self::assertResponseStatusCodeSame(503);
    }

    public function testOlderVersionSaysThatTheDatabaseIsNewer(): void
    {
        $this->db()->executeStatement("INSERT INTO doctrine_migration_versions (version, executed_at, execution_time) VALUES ('DoctrineMigrations\\Version29990101000000', now(), 1)");
        try {
            $command = $this->update();
        } finally {
            $this->db()->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE '%Version2999%'");
        }

        self::assertSame(0, $command->getStatusCode());
        self::assertStringContainsString('It was made by a newer version of CUG', $command->getDisplay());
    }

    /** Any other mistake with the database is still an error, and is logged as one. */
    public function testOtherErrorsAreNotHidden(): void
    {
        $this->signIn($this->ana);
        $this->db()->executeStatement('ALTER TABLE venue RENAME COLUMN name TO name_before');
        try {
            $this->get('/');
        } finally {
            $this->db()->executeStatement('ALTER TABLE venue RENAME COLUMN name_before TO name');
        }

        self::assertResponseStatusCodeSame(500);
    }

    private function goBack(): void
    {
        $migrations = static::getContainer()->get('doctrine.migrations.dependency_factory');
        $plan = $migrations->getMigrationPlanCalculator()->getPlanForVersions(array_map(static fn (string $version): Version => new Version($version), self::STEPS), Direction::DOWN);
        $migrations->getMigrator()->migrate($plan, new MigratorConfiguration());
        // Every step can only be used once in a process.
        $this->restartWith([]);
        $this->signIn($this->ana);
    }

    private function update(): CommandTester
    {
        $command = new CommandTester(new Application(self::$kernel ?? throw new \LogicException())->find('app:database:update'));
        $command->execute([]);

        return $command;
    }
}
