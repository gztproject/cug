<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Versions of the Unbound 512 app to download';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_release (id UUID NOT NULL, version VARCHAR(40) NOT NULL, note TEXT DEFAULT NULL, storage_key VARCHAR(80) NOT NULL, size INT NOT NULL, sha256 VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_app_release_version ON app_release (version)');
        $this->addSql('CREATE UNIQUE INDEX uniq_app_release_storage_key ON app_release (storage_key)');
        $this->addSql('CREATE INDEX IDX_731A8350B03A8386 ON app_release (created_by_id)');
        $this->addSql('CREATE INDEX IDX_731A8350896DBBDE ON app_release (updated_by_id)');
        $this->addSql('ALTER TABLE app_release ADD CONSTRAINT FK_731A8350B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_release ADD CONSTRAINT FK_731A8350896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE app_release');
    }
}
