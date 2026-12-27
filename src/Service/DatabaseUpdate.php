<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\Migrations\Version\Direction;
use Doctrine\Migrations\Version\Version;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Whether the tables fit this version of CUG, and what makes them fit. */
final readonly class DatabaseUpdate
{
    /** Any number, but the same everywhere: when two containers start together, one waits for the other. */
    private const int LOCK = 512_001;

    public function __construct(
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private Connection $connection,
    ) {
    }

    public function isPending(): bool
    {
        return [] !== $this->pending();
    }

    /** After going back to an older version of CUG. */
    public function isDatabaseNewer(): bool
    {
        return \count($this->migrations->getMigrationStatusCalculator()->getExecutedUnavailableMigrations()) > 0;
    }

    /**
     * All or nothing: if one step fails, the tables stay as they were, and the version before still works with them.
     *
     * @return int the number of steps
     */
    public function run(): int
    {
        // The library would log a failed step with the values of a row, and those can be contact details.
        // Whoever calls this says what went wrong.
        $this->migrations->unfreeze();
        $this->migrations->setService(LoggerInterface::class, new NullLogger());
        $this->connection->executeStatement('SELECT pg_advisory_lock(?)', [self::LOCK]);
        try {
            $this->migrations->getMetadataStorage()->ensureInitialized();
            $pending = $this->pending();
            if ([] !== $pending) {
                $plan = $this->migrations->getMigrationPlanCalculator()->getPlanForVersions($pending, Direction::UP);
                $this->migrations->getMigrator()->migrate($plan, new MigratorConfiguration()->setAllOrNothing(true));
            }

            return \count($pending);
        } finally {
            $this->connection->executeStatement('SELECT pg_advisory_unlock(?)', [self::LOCK]);
        }
    }

    /** @return list<Version> */
    private function pending(): array
    {
        return array_values(array_map(
            static fn (AvailableMigration $migration): Version => $migration->getVersion(),
            $this->migrations->getMigrationStatusCalculator()->getNewMigrations()->getItems(),
        ));
    }
}
