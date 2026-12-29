<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Shared calendars, and the events from them that wait for review';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE external_calendar (id UUID NOT NULL, name VARCHAR(160) NOT NULL, sealed_address TEXT NOT NULL, address_hash VARCHAR(64) NOT NULL, host VARCHAR(255) NOT NULL, kind VARCHAR(10) NOT NULL, starts_with_call BOOLEAN DEFAULT false NOT NULL, next_read_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_read_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, failures INT DEFAULT 0 NOT NULL, problem VARCHAR(20) DEFAULT NULL, etag VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, crew_id UUID NOT NULL, show_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_external_calendar_address ON external_calendar (crew_id, address_hash)');
        $this->addSql('CREATE INDEX IDX_81A513B55FE259F6 ON external_calendar (crew_id)');
        $this->addSql('CREATE INDEX IDX_81A513B5D0C1FC64 ON external_calendar (show_id)');
        $this->addSql('CREATE INDEX IDX_81A513B5B03A8386 ON external_calendar (created_by_id)');
        $this->addSql('CREATE INDEX IDX_81A513B5896DBBDE ON external_calendar (updated_by_id)');
        $this->addSql('CREATE TABLE incoming_event (id UUID NOT NULL, source_key VARCHAR(64) NOT NULL, series_key VARCHAR(64) NOT NULL, title TEXT NOT NULL, location TEXT DEFAULT NULL, description TEXT DEFAULT NULL, starts_on DATE NOT NULL, ends_on DATE DEFAULT NULL, start_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL, end_time TIME(0) WITHOUT TIME ZONE DEFAULT NULL, state VARCHAR(10) NOT NULL, confirmed JSON DEFAULT \'{}\' NOT NULL, first_seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, announced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, calendar_id UUID NOT NULL, performance_id UUID DEFAULT NULL, decided_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_incoming_event_state ON incoming_event (state)');
        $this->addSql('CREATE UNIQUE INDEX uniq_incoming_event ON incoming_event (calendar_id, source_key)');
        $this->addSql('CREATE INDEX IDX_C4383C03A40A2C8 ON incoming_event (calendar_id)');
        $this->addSql('CREATE INDEX IDX_C4383C03B91ADEEE ON incoming_event (performance_id)');
        $this->addSql('CREATE INDEX IDX_C4383C03E26B496B ON incoming_event (decided_by_id)');
        $this->addSql('ALTER TABLE external_calendar ADD CONSTRAINT FK_81A513B55FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE external_calendar ADD CONSTRAINT FK_81A513B5D0C1FC64 FOREIGN KEY (show_id) REFERENCES show (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE external_calendar ADD CONSTRAINT FK_81A513B5B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE external_calendar ADD CONSTRAINT FK_81A513B5896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE incoming_event ADD CONSTRAINT FK_C4383C03A40A2C8 FOREIGN KEY (calendar_id) REFERENCES external_calendar (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE incoming_event ADD CONSTRAINT FK_C4383C03B91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE incoming_event ADD CONSTRAINT FK_C4383C03E26B496B FOREIGN KEY (decided_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE incoming_event');
        $this->addSql('DROP TABLE external_calendar');
    }
}
