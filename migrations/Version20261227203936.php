<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227203936 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'A calendar that crews can turn on: times, who works, and links for other calendars';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE assignment (id UUID NOT NULL, task VARCHAR(80) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, performance_id UUID NOT NULL, crew_id UUID NOT NULL, user_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_assignment ON assignment (performance_id, crew_id, user_id)');
        $this->addSql('CREATE INDEX IDX_30C544BAB91ADEEE ON assignment (performance_id)');
        $this->addSql('CREATE INDEX IDX_30C544BA5FE259F6 ON assignment (crew_id)');
        $this->addSql('CREATE INDEX IDX_30C544BAA76ED395 ON assignment (user_id)');
        $this->addSql('CREATE INDEX IDX_30C544BAB03A8386 ON assignment (created_by_id)');
        $this->addSql('CREATE INDEX IDX_30C544BA896DBBDE ON assignment (updated_by_id)');
        $this->addSql('CREATE TABLE calendar_link (id UUID NOT NULL, token_hash VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_read_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, user_id UUID NOT NULL, crew_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_link_token ON calendar_link (token_hash)');
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_link_crew ON calendar_link (user_id, crew_id) WHERE (crew_id IS NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_calendar_link_own ON calendar_link (user_id) WHERE (crew_id IS NULL)');
        $this->addSql('CREATE INDEX IDX_643A1AA5A76ED395 ON calendar_link (user_id)');
        $this->addSql('CREATE INDEX IDX_643A1AA55FE259F6 ON calendar_link (crew_id)');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BAB91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BA5FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BAA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BAB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BA896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE calendar_link ADD CONSTRAINT FK_643A1AA5A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE calendar_link ADD CONSTRAINT FK_643A1AA55FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew ADD calendar_enabled BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE performance ADD call_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE performance ADD start_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE performance ADD end_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BAB91ADEEE');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BA5FE259F6');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BAA76ED395');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BAB03A8386');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BA896DBBDE');
        $this->addSql('ALTER TABLE calendar_link DROP CONSTRAINT FK_643A1AA5A76ED395');
        $this->addSql('ALTER TABLE calendar_link DROP CONSTRAINT FK_643A1AA55FE259F6');
        $this->addSql('DROP TABLE assignment');
        $this->addSql('DROP TABLE calendar_link');
        $this->addSql('ALTER TABLE crew DROP calendar_enabled');
        $this->addSql('ALTER TABLE performance DROP call_time');
        $this->addSql('ALTER TABLE performance DROP start_time');
        $this->addSql('ALTER TABLE performance DROP end_time');
    }
}
