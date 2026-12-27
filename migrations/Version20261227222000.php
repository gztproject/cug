<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227222000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Previews for HEIC photos that were uploaded before they could be shown';
    }

    public function up(Schema $schema): void
    {
        // The pictures themselves are made when somebody first looks at them.
        $this->addSql("UPDATE attachment_revision SET preview_type = 'image' WHERE preview_type = 'none' AND mime_type IN ('image/heic', 'image/heif')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE attachment_revision SET preview_type = 'none' WHERE mime_type IN ('image/heic', 'image/heif')");
    }
}
