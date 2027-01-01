<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Events of others, which are on the calendar without being a show';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE show ADD one_off BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // To the older version they are shows with one performance, so nothing is lost.
        $this->addSql('ALTER TABLE show DROP one_off');
    }
}
