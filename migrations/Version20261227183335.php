<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227183335 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lighting patches with their revisions, and the one a performance used';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE patch (id UUID NOT NULL, name VARCHAR(120) NOT NULL, external_id VARCHAR(16) DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, visibility VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, space_id UUID NOT NULL, owner_id UUID NOT NULL, crew_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_E22B963623575340 ON patch (space_id)');
        $this->addSql('CREATE INDEX IDX_E22B96367E3C61F9 ON patch (owner_id)');
        $this->addSql('CREATE INDEX IDX_E22B96365FE259F6 ON patch (crew_id)');
        $this->addSql('CREATE INDEX IDX_E22B9636B03A8386 ON patch (created_by_id)');
        $this->addSql('CREATE INDEX IDX_E22B9636896DBBDE ON patch (updated_by_id)');
        $this->addSql('CREATE TABLE patch_revision (id UUID NOT NULL, number INT NOT NULL, storage_key VARCHAR(80) NOT NULL, size INT NOT NULL, sha256 VARCHAR(64) NOT NULL, note TEXT DEFAULT NULL, format_version INT NOT NULL, head_count INT DEFAULT NULL, universes JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, patch_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_patch_revision ON patch_revision (patch_id, number)');
        $this->addSql('CREATE UNIQUE INDEX uniq_patch_revision_storage_key ON patch_revision (storage_key)');
        $this->addSql('CREATE INDEX IDX_6151836DCD00882C ON patch_revision (patch_id)');
        $this->addSql('CREATE INDEX IDX_6151836DB03A8386 ON patch_revision (created_by_id)');
        $this->addSql('CREATE INDEX IDX_6151836D896DBBDE ON patch_revision (updated_by_id)');
        $this->addSql('ALTER TABLE patch ADD CONSTRAINT FK_E22B963623575340 FOREIGN KEY (space_id) REFERENCES space (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch ADD CONSTRAINT FK_E22B96367E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch ADD CONSTRAINT FK_E22B96365FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch ADD CONSTRAINT FK_E22B9636B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch ADD CONSTRAINT FK_E22B9636896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch_revision ADD CONSTRAINT FK_6151836DCD00882C FOREIGN KEY (patch_id) REFERENCES patch (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch_revision ADD CONSTRAINT FK_6151836DB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE patch_revision ADD CONSTRAINT FK_6151836D896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE performance ADD patch_revision_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE performance ADD CONSTRAINT FK_82D796812A8C37C8 FOREIGN KEY (patch_revision_id) REFERENCES patch_revision (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_82D796812A8C37C8 ON performance (patch_revision_id)');

        // A rule the mapping can't express.
        $this->addSql('ALTER TABLE patch ADD CONSTRAINT chk_patch_scope CHECK (visibility = \'everyone\' OR (visibility = \'crew\' AND crew_id IS NOT NULL) OR (visibility = \'owner\' AND crew_id IS NULL))');
    }

    /** "app:files:verify --delete-stray" removes the patch files from the disk afterwards. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE performance DROP patch_revision_id');
        $this->addSql('DROP TABLE patch_revision');
        $this->addSql('DROP TABLE patch');
    }
}
