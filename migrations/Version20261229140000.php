<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'What people answer to being put on a performance, and people who work without an account';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contact ADD works_with_crew BOOLEAN DEFAULT false NOT NULL');
        // Whoever is on a performance already was told so and came: nobody is asked about the past.
        $this->addSql("ALTER TABLE assignment ADD answer VARCHAR(10) DEFAULT 'accepted' NOT NULL");
        $this->addSql('ALTER TABLE assignment ALTER answer DROP DEFAULT');
        $this->addSql('ALTER TABLE assignment ADD answered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD reason VARCHAR(300) DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD answer_told_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD contact_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD answered_by_id UUID DEFAULT NULL');
        $this->addSql('UPDATE assignment SET answered_at = created_at, answer_told_at = created_at');
        $this->addSql('ALTER TABLE assignment ALTER user_id DROP NOT NULL');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BAE7A1254A FOREIGN KEY (contact_id) REFERENCES contact (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT FK_30C544BA2FC55A77 FOREIGN KEY (answered_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD CONSTRAINT chk_assignment_one_person CHECK (num_nonnulls(user_id, contact_id) = 1)');
        $this->addSql('CREATE INDEX idx_assignment_answer ON assignment (answer)');
        $this->addSql('CREATE UNIQUE INDEX uniq_assignment_contact ON assignment (performance_id, crew_id, contact_id)');
        $this->addSql('CREATE INDEX IDX_30C544BAE7A1254A ON assignment (contact_id)');
        $this->addSql('CREATE INDEX IDX_30C544BA2FC55A77 ON assignment (answered_by_id)');
    }

    public function down(Schema $schema): void
    {
        // An older version knows only people with an account.
        $this->addSql('DELETE FROM assignment WHERE user_id IS NULL');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT chk_assignment_one_person');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BAE7A1254A');
        $this->addSql('ALTER TABLE assignment DROP CONSTRAINT FK_30C544BA2FC55A77');
        $this->addSql('DROP INDEX idx_assignment_answer');
        $this->addSql('DROP INDEX uniq_assignment_contact');
        $this->addSql('DROP INDEX IDX_30C544BAE7A1254A');
        $this->addSql('DROP INDEX IDX_30C544BA2FC55A77');
        $this->addSql('ALTER TABLE assignment DROP answer, DROP answered_at, DROP reason, DROP answer_told_at, DROP contact_id, DROP answered_by_id');
        $this->addSql('ALTER TABLE assignment ALTER user_id SET NOT NULL');
        $this->addSql('ALTER TABLE contact DROP works_with_crew');
    }
}
