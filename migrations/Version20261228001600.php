<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228001600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Seating plans of a space';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE seating_plan (id UUID NOT NULL, name VARCHAR(120) NOT NULL, remarks TEXT DEFAULT NULL, sections JSON NOT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, space_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_DD693D3723575340 ON seating_plan (space_id)');
        $this->addSql('CREATE INDEX IDX_DD693D37B03A8386 ON seating_plan (created_by_id)');
        $this->addSql('CREATE INDEX IDX_DD693D37896DBBDE ON seating_plan (updated_by_id)');
        $this->addSql('ALTER TABLE seating_plan ADD CONSTRAINT FK_DD693D3723575340 FOREIGN KEY (space_id) REFERENCES space (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE seating_plan ADD CONSTRAINT FK_DD693D37B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE seating_plan ADD CONSTRAINT FK_DD693D37896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE seating_plan');
    }
}
