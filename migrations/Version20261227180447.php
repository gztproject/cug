<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227180447 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Shows, performances, contacts at shows, and files on shows and performances';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE performance (id UUID NOT NULL, starts_on DATE NOT NULL, ends_on DATE DEFAULT NULL, notes TEXT DEFAULT NULL, problems TEXT DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, show_id UUID NOT NULL, space_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_performance_starts_on ON performance (starts_on)');
        $this->addSql('CREATE INDEX IDX_82D79681D0C1FC64 ON performance (show_id)');
        $this->addSql('CREATE INDEX IDX_82D7968123575340 ON performance (space_id)');
        $this->addSql('CREATE INDEX IDX_82D79681B03A8386 ON performance (created_by_id)');
        $this->addSql('CREATE INDEX IDX_82D79681896DBBDE ON performance (updated_by_id)');
        $this->addSql('CREATE TABLE show (id UUID NOT NULL, title VARCHAR(160) NOT NULL, company VARCHAR(160) DEFAULT NULL, status VARCHAR(10) NOT NULL, description TEXT DEFAULT NULL, remarks TEXT DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, visibility VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, owner_id UUID NOT NULL, crew_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_show_title ON show (title)');
        $this->addSql('CREATE INDEX IDX_320ED9017E3C61F9 ON show (owner_id)');
        $this->addSql('CREATE INDEX IDX_320ED9015FE259F6 ON show (crew_id)');
        $this->addSql('CREATE INDEX IDX_320ED901B03A8386 ON show (created_by_id)');
        $this->addSql('CREATE INDEX IDX_320ED901896DBBDE ON show (updated_by_id)');
        $this->addSql('CREATE TABLE show_contact (id UUID NOT NULL, role VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, contact_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, show_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_show_contact ON show_contact (show_id, contact_id)');
        $this->addSql('CREATE INDEX IDX_2B30CBDBE7A1254A ON show_contact (contact_id)');
        $this->addSql('CREATE INDEX IDX_2B30CBDBB03A8386 ON show_contact (created_by_id)');
        $this->addSql('CREATE INDEX IDX_2B30CBDB896DBBDE ON show_contact (updated_by_id)');
        $this->addSql('CREATE INDEX IDX_2B30CBDBD0C1FC64 ON show_contact (show_id)');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D79681D0C1FC64 FOREIGN KEY (show_id) REFERENCES show (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D7968123575340 FOREIGN KEY (space_id) REFERENCES space (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D79681B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D79681896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show ADD CONSTRAINT FK_320ED9017E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show ADD CONSTRAINT FK_320ED9015FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show ADD CONSTRAINT FK_320ED901B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show ADD CONSTRAINT FK_320ED901896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show_contact ADD CONSTRAINT FK_2B30CBDBE7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show_contact ADD CONSTRAINT FK_2B30CBDBB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show_contact ADD CONSTRAINT FK_2B30CBDB896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE show_contact ADD CONSTRAINT FK_2B30CBDBD0C1FC64 FOREIGN KEY (show_id) REFERENCES show (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD show_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE attachment ADD performance_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BBD0C1FC64 FOREIGN KEY (show_id) REFERENCES show (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BBB91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_795FD9BBD0C1FC64 ON attachment (show_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BBB91ADEEE ON attachment (performance_id)');

        // Rules the mapping can't express.
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT chk_attachment_one_target');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT chk_attachment_one_target CHECK (num_nonnulls(venue_id, space_id, show_id, performance_id) = 1)');
        $this->addSql('ALTER TABLE show ADD CONSTRAINT chk_show_scope CHECK (visibility = \'everyone\' OR (visibility = \'crew\' AND crew_id IS NOT NULL) OR (visibility = \'owner\' AND crew_id IS NULL))');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT chk_performance_dates CHECK (ends_on >= starts_on)');
    }

    /** Files on shows and performances go too. "app:files:verify --delete-stray" removes them from the disk afterwards. */
    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM attachment WHERE show_id IS NOT NULL OR performance_id IS NOT NULL');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT chk_attachment_one_target');
        $this->addSql('ALTER TABLE attachment DROP show_id');
        $this->addSql('ALTER TABLE attachment DROP performance_id');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT chk_attachment_one_target CHECK (num_nonnulls(venue_id, space_id) = 1)');
        $this->addSql('DROP TABLE performance');
        $this->addSql('DROP TABLE show_contact');
        $this->addSql('DROP TABLE show');
    }
}
