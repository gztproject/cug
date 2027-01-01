<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Performances at a place that is no venue';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE performance ADD place_name VARCHAR(160) DEFAULT NULL, ADD place_address VARCHAR(255) DEFAULT NULL, ALTER space_id DROP NOT NULL');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT chk_performance_one_place CHECK (num_nonnulls(space_id, place_name) = 1 AND (place_address IS NULL OR place_name IS NOT NULL))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE performance DROP CONSTRAINT chk_performance_one_place');
        // The older version has no room for them.
        $this->addSql('DELETE FROM performance WHERE space_id IS NULL');
        $this->addSql('ALTER TABLE performance DROP place_name, DROP place_address, ALTER space_id SET NOT NULL');
    }
}
