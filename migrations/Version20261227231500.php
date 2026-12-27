<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227231500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Equipment is sorted into a tree, and the text that did this before may stay empty';
    }

    public function up(Schema $schema): void
    {
        // What is here already stays unsorted. A guess from the text would look as if somebody had decided it.
        $this->addSql('ALTER TABLE equipment_item ADD kind VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment_item ALTER category DROP NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE equipment_item SET category = COALESCE(kind, '-') WHERE category IS NULL");
        $this->addSql('ALTER TABLE equipment_item ALTER category SET NOT NULL');
        $this->addSql('ALTER TABLE equipment_item DROP kind');
    }
}
