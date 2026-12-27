<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227211500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Exchange of venues between installations: links, origins, general phone and email, waiting imports';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE installation (id UUID NOT NULL, only_one BOOLEAN DEFAULT true NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_installation ON installation (only_one)');
        $this->addSql('CREATE TABLE venue_origin (id UUID NOT NULL, source_name VARCHAR(160) NOT NULL, confidence VARCHAR(10) DEFAULT NULL, checked_on DATE DEFAULT NULL, notes TEXT DEFAULT NULL, sources JSON NOT NULL, attribution JSON NOT NULL, parts JSON NOT NULL, imported_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, source_id UUID NOT NULL, record_id UUID NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_origin_record ON venue_origin (record_id, source_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_origin_venue_record ON venue_origin (venue_id, source_id, record_id)');
        $this->addSql('CREATE INDEX IDX_C69EAA6440A73EBA ON venue_origin (venue_id)');
        $this->addSql('CREATE INDEX IDX_C69EAA64B03A8386 ON venue_origin (created_by_id)');
        $this->addSql('CREATE INDEX IDX_C69EAA64896DBBDE ON venue_origin (updated_by_id)');
        $this->addSql('CREATE TABLE venue_import (id UUID NOT NULL, content TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_85213267A76ED395 ON venue_import (user_id)');
        $this->addSql('CREATE TABLE venue_link (id UUID NOT NULL, title VARCHAR(200) NOT NULL, url VARCHAR(2000) NOT NULL, kind VARCHAR(10) NOT NULL, format VARCHAR(20) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_808A945940A73EBA ON venue_link (venue_id)');
        $this->addSql('CREATE INDEX IDX_808A9459B03A8386 ON venue_link (created_by_id)');
        $this->addSql('CREATE INDEX IDX_808A9459896DBBDE ON venue_link (updated_by_id)');
        $this->addSql('ALTER TABLE venue_origin ADD CONSTRAINT FK_C69EAA6440A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_origin ADD CONSTRAINT FK_C69EAA64B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_origin ADD CONSTRAINT FK_C69EAA64896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_import ADD CONSTRAINT FK_85213267A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_link ADD CONSTRAINT FK_808A945940A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_link ADD CONSTRAINT FK_808A9459B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_link ADD CONSTRAINT FK_808A9459896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue ADD phone VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE venue ADD email VARCHAR(180) DEFAULT NULL');

        // Rules the mapping can't express.
        $this->addSql('ALTER TABLE installation ADD CONSTRAINT chk_installation_only CHECK (only_one)');
        $this->addSql("ALTER TABLE venue_link ADD CONSTRAINT chk_link_web CHECK (url ~* '^https?://')");

        // From now on others can remember what came from here. The backup has it, so it survives a move.
        $this->addSql('INSERT INTO installation (id) VALUES (gen_random_uuid())');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM activity_entry WHERE action = 'imported'");
        $this->addSql('DROP TABLE installation');
        $this->addSql('DROP TABLE venue_import');
        $this->addSql('DROP TABLE venue_link');
        $this->addSql('DROP TABLE venue_origin');
        $this->addSql('ALTER TABLE venue DROP phone');
        $this->addSql('ALTER TABLE venue DROP email');
    }
}
