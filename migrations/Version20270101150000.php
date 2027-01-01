<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Claude may sign in to read and to hand in venues, and those wait side by side';
    }

    public function up(Schema $schema): void
    {
        // Two, so that a person sees in their profile which one it is. Neither has a secret: both prove themselves with
        // PKCE. Claude Code listens at "localhost", where the library wants the exact port (README.md names it).
        // Neither works before MCP_ENABLED is on.
        $this->addSql("INSERT INTO oauth2_client (identifier, name, secret, redirect_uris, grants, scopes, active, allow_plain_text_pkce) VALUES ('claude', 'Claude', NULL, 'https://claude.ai/api/mcp/auth_callback', 'authorization_code refresh_token', 'mcp', TRUE, FALSE)");
        $this->addSql("INSERT INTO oauth2_client (identifier, name, secret, redirect_uris, grants, scopes, active, allow_plain_text_pkce) VALUES ('claude-code', 'Claude Code', NULL, 'http://localhost:8512/callback', 'authorization_code refresh_token', 'mcp', TRUE, FALSE)");
        $this->addSql('DROP INDEX uniq_85213267a76ed395');
        $this->addSql('CREATE INDEX IDX_85213267A76ED395 ON venue_import (user_id)');
        $this->addSql('ALTER TABLE venue_import ADD handed_in_by VARCHAR(128) DEFAULT NULL');
        $this->addSql('ALTER TABLE venue_import ADD venue_name VARCHAR(160) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM oauth2_client WHERE identifier IN ('claude', 'claude-code')");
        $this->addSql('DELETE FROM venue_import WHERE handed_in_by IS NOT NULL');
        $this->addSql('ALTER TABLE venue_import DROP venue_name');
        $this->addSql('ALTER TABLE venue_import DROP handed_in_by');
        $this->addSql('DROP INDEX IDX_85213267A76ED395');
        $this->addSql('CREATE UNIQUE INDEX uniq_85213267a76ed395 ON venue_import (user_id)');
    }
}
