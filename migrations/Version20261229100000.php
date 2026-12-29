<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notifications: devices that get them, and who was told about their work';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE push_device (id UUID NOT NULL, endpoint TEXT NOT NULL, endpoint_hash VARCHAR(64) NOT NULL, public_key VARCHAR(100) NOT NULL, auth_token VARCHAR(40) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_push_device_endpoint ON push_device (endpoint_hash)');
        $this->addSql('CREATE INDEX IDX_229567AEA76ED395 ON push_device (user_id)');
        $this->addSql('ALTER TABLE push_device ADD CONSTRAINT FK_229567AEA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE assignment ADD announced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        // Nobody gets a notification about what they were assigned to before there were any.
        $this->addSql('UPDATE assignment SET announced_at = created_at');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE assignment DROP announced_at');
        $this->addSql('DROP TABLE push_device');
    }
}
