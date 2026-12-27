<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227192818 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crew administrators, invitations, owners of venues, contacts who are users, and ideas';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE idea (id UUID NOT NULL, message TEXT NOT NULL, page VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_A8BCA45B03A8386 ON idea (created_by_id)');
        $this->addSql('CREATE TABLE invitation (id UUID NOT NULL, name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, role VARCHAR(10) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, crew_id UUID NOT NULL, contact_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_invitation_token ON invitation (token_hash)');
        $this->addSql('CREATE UNIQUE INDEX uniq_invitation_crew_email ON invitation (crew_id, email)');
        $this->addSql('CREATE INDEX IDX_F11D61A25FE259F6 ON invitation (crew_id)');
        $this->addSql('CREATE INDEX IDX_F11D61A2E7A1254A ON invitation (contact_id)');
        $this->addSql('CREATE INDEX IDX_F11D61A2B03A8386 ON invitation (created_by_id)');
        $this->addSql('CREATE INDEX IDX_F11D61A2896DBBDE ON invitation (updated_by_id)');
        $this->addSql('CREATE TABLE venue_claim (id UUID NOT NULL, note TEXT DEFAULT NULL, status VARCHAR(10) NOT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, crew_id UUID NOT NULL, decided_by_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_claim_open ON venue_claim (venue_id, crew_id) WHERE ((status)::text = \'open\'::text)');
        $this->addSql('CREATE INDEX IDX_7FD2D3F040A73EBA ON venue_claim (venue_id)');
        $this->addSql('CREATE INDEX IDX_7FD2D3F05FE259F6 ON venue_claim (crew_id)');
        $this->addSql('CREATE INDEX IDX_7FD2D3F0E26B496B ON venue_claim (decided_by_id)');
        $this->addSql('CREATE INDEX IDX_7FD2D3F0B03A8386 ON venue_claim (created_by_id)');
        $this->addSql('CREATE INDEX IDX_7FD2D3F0896DBBDE ON venue_claim (updated_by_id)');
        $this->addSql('ALTER TABLE idea ADD CONSTRAINT FK_A8BCA45B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A25FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A2E7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A2B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE invitation ADD CONSTRAINT FK_F11D61A2896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_claim ADD CONSTRAINT FK_7FD2D3F040A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_claim ADD CONSTRAINT FK_7FD2D3F05FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_claim ADD CONSTRAINT FK_7FD2D3F0E26B496B FOREIGN KEY (decided_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_claim ADD CONSTRAINT FK_7FD2D3F0B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_claim ADD CONSTRAINT FK_7FD2D3F0896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE contact ADD account_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_4C62E6389B6B5FBA FOREIGN KEY (account_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_4C62E6389B6B5FBA ON contact (account_id)');
        $this->addSql('ALTER TABLE venue ADD owner_confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');

        // Rules the mapping can't express.
        $this->addSql("ALTER TABLE venue ADD CONSTRAINT chk_venue_owner_shares CHECK (owner_confirmed_at IS NULL OR (crew_id IS NOT NULL AND visibility = 'everyone'))");
        $this->addSql("ALTER TABLE venue_claim ADD CONSTRAINT chk_claim_decided CHECK ((status = 'open') = (decided_at IS NULL))");

        // Until now only administrators of the site looked after crews. In their own crews they go on doing that.
        $this->addSql("UPDATE crew_membership SET role = 'admin' WHERE role = 'editor' AND source = 'manual' AND user_id IN (SELECT id FROM app_user WHERE admin)");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE crew_membership SET role = 'editor' WHERE role = 'admin'");
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT chk_venue_owner_shares');
        $this->addSql('DROP TABLE idea');
        $this->addSql('DROP TABLE invitation');
        $this->addSql('DROP TABLE venue_claim');
        $this->addSql('ALTER TABLE contact DROP CONSTRAINT FK_4C62E6389B6B5FBA');
        $this->addSql('DROP INDEX IDX_4C62E6389B6B5FBA');
        $this->addSql('ALTER TABLE contact DROP account_id');
        $this->addSql('ALTER TABLE venue DROP owner_confirmed_at');
    }
}
