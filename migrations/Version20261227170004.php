<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227170004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Users, crews, venues, contacts, equipment, attachments, feedback and the activity log';
    }

    public function up(Schema $schema): void
    {
        // For the search, so that "skofja" finds "Škofja".
        $this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');
        $this->addSql('CREATE TABLE activity_entry (id UUID NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, action VARCHAR(10) NOT NULL, subject_type VARCHAR(40) NOT NULL, subject_id UUID NOT NULL, subject_label VARCHAR(400) DEFAULT NULL, changed_fields JSON NOT NULL, actor_id UUID DEFAULT NULL, crew_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_activity_occurred ON activity_entry (occurred_at)');
        $this->addSql('CREATE INDEX IDX_3523ABC310DAF24A ON activity_entry (actor_id)');
        $this->addSql('CREATE INDEX IDX_3523ABC35FE259F6 ON activity_entry (crew_id)');
        $this->addSql('CREATE TABLE app_user (id UUID NOT NULL, name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, admin BOOLEAN NOT NULL, active BOOLEAN NOT NULL, password_hash VARCHAR(255) DEFAULT NULL, oidc_issuer VARCHAR(255) DEFAULT NULL, oidc_subject VARCHAR(255) DEFAULT NULL, locale VARCHAR(10) DEFAULT NULL, last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_oidc_identity ON app_user (oidc_issuer, oidc_subject)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_local_email ON app_user (email) WHERE (password_hash IS NOT NULL)');
        $this->addSql('CREATE INDEX IDX_88BDF3E9B03A8386 ON app_user (created_by_id)');
        $this->addSql('CREATE INDEX IDX_88BDF3E9896DBBDE ON app_user (updated_by_id)');
        $this->addSql('CREATE TABLE attachment (id UUID NOT NULL, kind VARCHAR(10) NOT NULL, title VARCHAR(200) NOT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, visibility VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID DEFAULT NULL, space_id UUID DEFAULT NULL, owner_id UUID NOT NULL, crew_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_795FD9BB40A73EBA ON attachment (venue_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BB23575340 ON attachment (space_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BB7E3C61F9 ON attachment (owner_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BB5FE259F6 ON attachment (crew_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BBB03A8386 ON attachment (created_by_id)');
        $this->addSql('CREATE INDEX IDX_795FD9BB896DBBDE ON attachment (updated_by_id)');
        $this->addSql('CREATE TABLE attachment_revision (id UUID NOT NULL, number INT NOT NULL, storage_key VARCHAR(80) NOT NULL, original_filename VARCHAR(255) NOT NULL, mime_type VARCHAR(255) NOT NULL, size BIGINT NOT NULL, sha256 VARCHAR(64) NOT NULL, preview_type VARCHAR(10) NOT NULL, note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, attachment_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_attachment_revision ON attachment_revision (attachment_id, number)');
        $this->addSql('CREATE UNIQUE INDEX uniq_revision_storage_key ON attachment_revision (storage_key)');
        $this->addSql('CREATE INDEX IDX_6970A68C464E68B ON attachment_revision (attachment_id)');
        $this->addSql('CREATE INDEX IDX_6970A68CB03A8386 ON attachment_revision (created_by_id)');
        $this->addSql('CREATE INDEX IDX_6970A68C896DBBDE ON attachment_revision (updated_by_id)');
        $this->addSql('CREATE TABLE contact (id UUID NOT NULL, name VARCHAR(160) NOT NULL, organisation VARCHAR(160) DEFAULT NULL, phone VARCHAR(60) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, remarks TEXT DEFAULT NULL, visibility VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, owner_id UUID NOT NULL, crew_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_contact_name ON contact (name)');
        $this->addSql('CREATE INDEX IDX_4C62E6387E3C61F9 ON contact (owner_id)');
        $this->addSql('CREATE INDEX IDX_4C62E6385FE259F6 ON contact (crew_id)');
        $this->addSql('CREATE INDEX IDX_4C62E638B03A8386 ON contact (created_by_id)');
        $this->addSql('CREATE INDEX IDX_4C62E638896DBBDE ON contact (updated_by_id)');
        $this->addSql('CREATE TABLE crew (id UUID NOT NULL, name VARCHAR(80) NOT NULL, slug VARCHAR(60) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_crew_slug ON crew (slug)');
        $this->addSql('CREATE INDEX IDX_894940B2B03A8386 ON crew (created_by_id)');
        $this->addSql('CREATE INDEX IDX_894940B2896DBBDE ON crew (updated_by_id)');
        $this->addSql('CREATE TABLE crew_membership (id UUID NOT NULL, role VARCHAR(10) NOT NULL, source VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, crew_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_membership_user_crew ON crew_membership (user_id, crew_id)');
        $this->addSql('CREATE INDEX IDX_42ACC9B2A76ED395 ON crew_membership (user_id)');
        $this->addSql('CREATE INDEX IDX_42ACC9B25FE259F6 ON crew_membership (crew_id)');
        $this->addSql('CREATE INDEX IDX_42ACC9B2B03A8386 ON crew_membership (created_by_id)');
        $this->addSql('CREATE INDEX IDX_42ACC9B2896DBBDE ON crew_membership (updated_by_id)');
        $this->addSql('CREATE TABLE equipment_item (id UUID NOT NULL, category VARCHAR(80) NOT NULL, manufacturer VARCHAR(120) DEFAULT NULL, model VARCHAR(160) NOT NULL, quantity INT NOT NULL, location VARCHAR(160) DEFAULT NULL, item_condition VARCHAR(10) NOT NULL, remarks TEXT DEFAULT NULL, last_checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, space_id UUID DEFAULT NULL, last_checked_by_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_259FF41840A73EBA ON equipment_item (venue_id)');
        $this->addSql('CREATE INDEX IDX_259FF41823575340 ON equipment_item (space_id)');
        $this->addSql('CREATE INDEX IDX_259FF4184D96B811 ON equipment_item (last_checked_by_id)');
        $this->addSql('CREATE INDEX IDX_259FF418B03A8386 ON equipment_item (created_by_id)');
        $this->addSql('CREATE INDEX IDX_259FF418896DBBDE ON equipment_item (updated_by_id)');
        $this->addSql('CREATE TABLE space (id UUID NOT NULL, name VARCHAR(120) NOT NULL, stage_width NUMERIC(6, 2) DEFAULT NULL, stage_depth NUMERIC(6, 2) DEFAULT NULL, stage_height NUMERIC(6, 2) DEFAULT NULL, capacity INT DEFAULT NULL, power TEXT DEFAULT NULL, dmx_points TEXT DEFAULT NULL, rigging TEXT DEFAULT NULL, remarks TEXT DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_2972C13A40A73EBA ON space (venue_id)');
        $this->addSql('CREATE INDEX IDX_2972C13AB03A8386 ON space (created_by_id)');
        $this->addSql('CREATE INDEX IDX_2972C13A896DBBDE ON space (updated_by_id)');
        $this->addSql('CREATE TABLE venue (id UUID NOT NULL, name VARCHAR(160) NOT NULL, address VARCHAR(255) DEFAULT NULL, city VARCHAR(120) DEFAULT NULL, country VARCHAR(2) DEFAULT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, website VARCHAR(255) DEFAULT NULL, access TEXT DEFAULT NULL, remarks TEXT DEFAULT NULL, last_checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, visibility VARCHAR(10) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_checked_by_id UUID DEFAULT NULL, owner_id UUID NOT NULL, crew_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_venue_name ON venue (name)');
        $this->addSql('CREATE INDEX IDX_91911B0D4D96B811 ON venue (last_checked_by_id)');
        $this->addSql('CREATE INDEX IDX_91911B0D7E3C61F9 ON venue (owner_id)');
        $this->addSql('CREATE INDEX IDX_91911B0D5FE259F6 ON venue (crew_id)');
        $this->addSql('CREATE INDEX IDX_91911B0DB03A8386 ON venue (created_by_id)');
        $this->addSql('CREATE INDEX IDX_91911B0D896DBBDE ON venue (updated_by_id)');
        $this->addSql('CREATE TABLE venue_contact (id UUID NOT NULL, role VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, contact_id UUID NOT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_venue_contact ON venue_contact (venue_id, contact_id)');
        $this->addSql('CREATE INDEX IDX_FCAA11E640A73EBA ON venue_contact (venue_id)');
        $this->addSql('CREATE INDEX IDX_FCAA11E6E7A1254A ON venue_contact (contact_id)');
        $this->addSql('CREATE INDEX IDX_FCAA11E6B03A8386 ON venue_contact (created_by_id)');
        $this->addSql('CREATE INDEX IDX_FCAA11E6896DBBDE ON venue_contact (updated_by_id)');
        $this->addSql('CREATE TABLE venue_feedback (id UUID NOT NULL, verdict VARCHAR(10) NOT NULL, status VARCHAR(10) NOT NULL, topic VARCHAR(12) DEFAULT NULL, message TEXT DEFAULT NULL, resolved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, venue_id UUID NOT NULL, resolved_by_id UUID DEFAULT NULL, created_by_id UUID DEFAULT NULL, updated_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_feedback_venue_status ON venue_feedback (venue_id, status)');
        $this->addSql('CREATE INDEX IDX_B3F2737C40A73EBA ON venue_feedback (venue_id)');
        $this->addSql('CREATE INDEX IDX_B3F2737C6713A32B ON venue_feedback (resolved_by_id)');
        $this->addSql('CREATE INDEX IDX_B3F2737CB03A8386 ON venue_feedback (created_by_id)');
        $this->addSql('CREATE INDEX IDX_B3F2737C896DBBDE ON venue_feedback (updated_by_id)');
        $this->addSql('ALTER TABLE activity_entry ADD CONSTRAINT FK_3523ABC310DAF24A FOREIGN KEY (actor_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE activity_entry ADD CONSTRAINT FK_3523ABC35FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BB40A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BB23575340 FOREIGN KEY (space_id) REFERENCES space (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BB7E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BB5FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BBB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT FK_795FD9BB896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment_revision ADD CONSTRAINT FK_6970A68C464E68B FOREIGN KEY (attachment_id) REFERENCES attachment (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment_revision ADD CONSTRAINT FK_6970A68CB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE attachment_revision ADD CONSTRAINT FK_6970A68C896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_4C62E6387E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_4C62E6385FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_4C62E638B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE contact ADD CONSTRAINT FK_4C62E638896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew ADD CONSTRAINT FK_894940B2B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew ADD CONSTRAINT FK_894940B2896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew_membership ADD CONSTRAINT FK_42ACC9B2A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew_membership ADD CONSTRAINT FK_42ACC9B25FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew_membership ADD CONSTRAINT FK_42ACC9B2B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE crew_membership ADD CONSTRAINT FK_42ACC9B2896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment_item ADD CONSTRAINT FK_259FF41840A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment_item ADD CONSTRAINT FK_259FF41823575340 FOREIGN KEY (space_id) REFERENCES space (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment_item ADD CONSTRAINT FK_259FF4184D96B811 FOREIGN KEY (last_checked_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment_item ADD CONSTRAINT FK_259FF418B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment_item ADD CONSTRAINT FK_259FF418896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE space ADD CONSTRAINT FK_2972C13A40A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE space ADD CONSTRAINT FK_2972C13AB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE space ADD CONSTRAINT FK_2972C13A896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT FK_91911B0D4D96B811 FOREIGN KEY (last_checked_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT FK_91911B0D7E3C61F9 FOREIGN KEY (owner_id) REFERENCES app_user (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT FK_91911B0D5FE259F6 FOREIGN KEY (crew_id) REFERENCES crew (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT FK_91911B0DB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT FK_91911B0D896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_contact ADD CONSTRAINT FK_FCAA11E640A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_contact ADD CONSTRAINT FK_FCAA11E6E7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_contact ADD CONSTRAINT FK_FCAA11E6B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_contact ADD CONSTRAINT FK_FCAA11E6896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_feedback ADD CONSTRAINT FK_B3F2737C40A73EBA FOREIGN KEY (venue_id) REFERENCES venue (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_feedback ADD CONSTRAINT FK_B3F2737C6713A32B FOREIGN KEY (resolved_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_feedback ADD CONSTRAINT FK_B3F2737CB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE venue_feedback ADD CONSTRAINT FK_B3F2737C896DBBDE FOREIGN KEY (updated_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');

        // Rules the mapping can't express. Milestone 2 adds shows and performances to the first one.
        $this->addSql('ALTER TABLE attachment ADD CONSTRAINT chk_attachment_one_target CHECK (num_nonnulls(venue_id, space_id) = 1)');
        foreach (['venue', 'contact', 'attachment'] as $table) {
            $this->addSql(\sprintf('ALTER TABLE %1$s ADD CONSTRAINT chk_%1$s_scope CHECK (visibility = \'everyone\' OR (visibility = \'crew\' AND crew_id IS NOT NULL) OR (visibility = \'owner\' AND crew_id IS NULL))', $table));
        }
        $this->addSql('ALTER TABLE venue ADD CONSTRAINT chk_venue_coordinates CHECK ((latitude IS NULL) = (longitude IS NULL))');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT chk_user_oidc_identity CHECK ((oidc_issuer IS NULL) = (oidc_subject IS NULL))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE activity_entry DROP CONSTRAINT FK_3523ABC310DAF24A');
        $this->addSql('ALTER TABLE activity_entry DROP CONSTRAINT FK_3523ABC35FE259F6');
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9B03A8386');
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9896DBBDE');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BB40A73EBA');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BB23575340');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BB7E3C61F9');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BB5FE259F6');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BBB03A8386');
        $this->addSql('ALTER TABLE attachment DROP CONSTRAINT FK_795FD9BB896DBBDE');
        $this->addSql('ALTER TABLE attachment_revision DROP CONSTRAINT FK_6970A68C464E68B');
        $this->addSql('ALTER TABLE attachment_revision DROP CONSTRAINT FK_6970A68CB03A8386');
        $this->addSql('ALTER TABLE attachment_revision DROP CONSTRAINT FK_6970A68C896DBBDE');
        $this->addSql('ALTER TABLE contact DROP CONSTRAINT FK_4C62E6387E3C61F9');
        $this->addSql('ALTER TABLE contact DROP CONSTRAINT FK_4C62E6385FE259F6');
        $this->addSql('ALTER TABLE contact DROP CONSTRAINT FK_4C62E638B03A8386');
        $this->addSql('ALTER TABLE contact DROP CONSTRAINT FK_4C62E638896DBBDE');
        $this->addSql('ALTER TABLE crew DROP CONSTRAINT FK_894940B2B03A8386');
        $this->addSql('ALTER TABLE crew DROP CONSTRAINT FK_894940B2896DBBDE');
        $this->addSql('ALTER TABLE crew_membership DROP CONSTRAINT FK_42ACC9B2A76ED395');
        $this->addSql('ALTER TABLE crew_membership DROP CONSTRAINT FK_42ACC9B25FE259F6');
        $this->addSql('ALTER TABLE crew_membership DROP CONSTRAINT FK_42ACC9B2B03A8386');
        $this->addSql('ALTER TABLE crew_membership DROP CONSTRAINT FK_42ACC9B2896DBBDE');
        $this->addSql('ALTER TABLE equipment_item DROP CONSTRAINT FK_259FF41840A73EBA');
        $this->addSql('ALTER TABLE equipment_item DROP CONSTRAINT FK_259FF41823575340');
        $this->addSql('ALTER TABLE equipment_item DROP CONSTRAINT FK_259FF4184D96B811');
        $this->addSql('ALTER TABLE equipment_item DROP CONSTRAINT FK_259FF418B03A8386');
        $this->addSql('ALTER TABLE equipment_item DROP CONSTRAINT FK_259FF418896DBBDE');
        $this->addSql('ALTER TABLE space DROP CONSTRAINT FK_2972C13A40A73EBA');
        $this->addSql('ALTER TABLE space DROP CONSTRAINT FK_2972C13AB03A8386');
        $this->addSql('ALTER TABLE space DROP CONSTRAINT FK_2972C13A896DBBDE');
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT FK_91911B0D4D96B811');
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT FK_91911B0D7E3C61F9');
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT FK_91911B0D5FE259F6');
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT FK_91911B0DB03A8386');
        $this->addSql('ALTER TABLE venue DROP CONSTRAINT FK_91911B0D896DBBDE');
        $this->addSql('ALTER TABLE venue_contact DROP CONSTRAINT FK_FCAA11E640A73EBA');
        $this->addSql('ALTER TABLE venue_contact DROP CONSTRAINT FK_FCAA11E6E7A1254A');
        $this->addSql('ALTER TABLE venue_contact DROP CONSTRAINT FK_FCAA11E6B03A8386');
        $this->addSql('ALTER TABLE venue_contact DROP CONSTRAINT FK_FCAA11E6896DBBDE');
        $this->addSql('ALTER TABLE venue_feedback DROP CONSTRAINT FK_B3F2737C40A73EBA');
        $this->addSql('ALTER TABLE venue_feedback DROP CONSTRAINT FK_B3F2737C6713A32B');
        $this->addSql('ALTER TABLE venue_feedback DROP CONSTRAINT FK_B3F2737CB03A8386');
        $this->addSql('ALTER TABLE venue_feedback DROP CONSTRAINT FK_B3F2737C896DBBDE');
        $this->addSql('DROP TABLE activity_entry');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE attachment');
        $this->addSql('DROP TABLE attachment_revision');
        $this->addSql('DROP TABLE contact');
        $this->addSql('DROP TABLE crew');
        $this->addSql('DROP TABLE crew_membership');
        $this->addSql('DROP TABLE equipment_item');
        $this->addSql('DROP TABLE space');
        $this->addSql('DROP TABLE venue');
        $this->addSql('DROP TABLE venue_contact');
        $this->addSql('DROP TABLE venue_feedback');
    }
}
