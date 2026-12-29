<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'What each person wants to be told and how, reminders, and news that waits to be told';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE app_user ADD notices JSON DEFAULT '[]' NOT NULL");
        $this->addSql('ALTER TABLE assignment ADD moved_from DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD reminded_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD nudged_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE assignment ADD chased_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE TABLE pending_news (id UUID NOT NULL, kind VARCHAR(12) NOT NULL, before JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, performance_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_pending_news_created ON pending_news (created_at)');
        $this->addSql('CREATE INDEX IDX_37B53416A76ED395 ON pending_news (user_id)');
        $this->addSql('CREATE INDEX IDX_37B53416B91ADEEE ON pending_news (performance_id)');
        $this->addSql('ALTER TABLE pending_news ADD CONSTRAINT FK_37B53416A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE pending_news ADD CONSTRAINT FK_37B53416B91ADEEE FOREIGN KEY (performance_id) REFERENCES performance (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE pending_news');
        $this->addSql('ALTER TABLE assignment DROP moved_from, DROP reminded_at, DROP nudged_at, DROP chased_at');
        $this->addSql('ALTER TABLE app_user DROP notices');
    }
}
