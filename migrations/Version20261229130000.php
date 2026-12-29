<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Whether a performance is an option, confirmed or cancelled';
    }

    public function up(Schema $schema): void
    {
        // Every date there is counts as confirmed: until now there was nothing else to be.
        $this->addSql("ALTER TABLE performance ADD status VARCHAR(12) DEFAULT 'confirmed' NOT NULL");
        $this->addSql('ALTER TABLE performance ALTER status DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE performance DROP status');
    }
}
