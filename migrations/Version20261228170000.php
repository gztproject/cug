<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The postal code of a venue';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE venue ADD postal_code VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE venue DROP postal_code');
    }
}
