<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227184012 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sign-in for apps: connected devices, their tokens, and requests that may be repeated';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE connected_device (id UUID NOT NULL, app VARCHAR(128) NOT NULL, name VARCHAR(60) DEFAULT NULL, connected_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_F097D203A76ED395 ON connected_device (user_id)');
        $this->addSql('CREATE TABLE device_token (refresh_token VARCHAR(80) NOT NULL, access_token VARCHAR(80) NOT NULL, issued_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, replaced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, device_id UUID NOT NULL, previous_refresh_token VARCHAR(80) DEFAULT NULL, PRIMARY KEY (refresh_token))');
        $this->addSql('CREATE INDEX IDX_99B2415CCF8FC9FA ON device_token (previous_refresh_token)');
        $this->addSql('CREATE INDEX idx_device_token_access_token ON device_token (access_token)');
        $this->addSql('CREATE INDEX IDX_99B2415C94A4C7D4 ON device_token (device_id)');
        $this->addSql('CREATE TABLE idempotency_key (idempotency_key VARCHAR(255) NOT NULL, fingerprint VARCHAR(64) NOT NULL, resource UUID DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (user_id, idempotency_key))');
        $this->addSql('CREATE INDEX IDX_7FD1C147A76ED395 ON idempotency_key (user_id)');
        $this->addSql('CREATE TABLE oauth2_access_token (identifier CHAR(80) NOT NULL, expiry TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_identifier VARCHAR(128) DEFAULT NULL, scopes TEXT DEFAULT NULL, revoked BOOLEAN NOT NULL, client VARCHAR(32) NOT NULL, PRIMARY KEY (identifier))');
        $this->addSql('CREATE INDEX IDX_454D9673C7440455 ON oauth2_access_token (client)');
        $this->addSql('CREATE TABLE oauth2_authorization_code (identifier CHAR(80) NOT NULL, expiry TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_identifier VARCHAR(128) DEFAULT NULL, scopes TEXT DEFAULT NULL, revoked BOOLEAN NOT NULL, client VARCHAR(32) NOT NULL, PRIMARY KEY (identifier))');
        $this->addSql('CREATE INDEX IDX_509FEF5FC7440455 ON oauth2_authorization_code (client)');
        $this->addSql('CREATE TABLE oauth2_client (name VARCHAR(128) NOT NULL, secret VARCHAR(128) DEFAULT NULL, redirect_uris TEXT DEFAULT NULL, grants TEXT DEFAULT NULL, scopes TEXT DEFAULT NULL, active BOOLEAN NOT NULL, allow_plain_text_pkce BOOLEAN DEFAULT false NOT NULL, identifier VARCHAR(32) NOT NULL, PRIMARY KEY (identifier))');
        $this->addSql('CREATE TABLE oauth2_refresh_token (identifier CHAR(80) NOT NULL, expiry TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, revoked BOOLEAN NOT NULL, access_token CHAR(80) DEFAULT NULL, PRIMARY KEY (identifier))');
        $this->addSql('CREATE INDEX IDX_4DD90732B6A2DD68 ON oauth2_refresh_token (access_token)');
        $this->addSql('ALTER TABLE connected_device ADD CONSTRAINT FK_F097D203A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE device_token ADD CONSTRAINT FK_99B2415C94A4C7D4 FOREIGN KEY (device_id) REFERENCES connected_device (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE device_token ADD CONSTRAINT fk_device_token_previous FOREIGN KEY (previous_refresh_token) REFERENCES device_token (refresh_token) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE idempotency_key ADD CONSTRAINT FK_7FD1C147A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE oauth2_access_token ADD CONSTRAINT FK_454D9673C7440455 FOREIGN KEY (client) REFERENCES oauth2_client (identifier) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE oauth2_authorization_code ADD CONSTRAINT FK_509FEF5FC7440455 FOREIGN KEY (client) REFERENCES oauth2_client (identifier) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE oauth2_refresh_token ADD CONSTRAINT FK_4DD90732B6A2DD68 FOREIGN KEY (access_token) REFERENCES oauth2_access_token (identifier) ON DELETE SET NULL');

        // The app on the phone. It has no secret, because a secret inside an app isn't one.
        $this->addSql('INSERT INTO oauth2_client (identifier, name, secret, redirect_uris, grants, scopes, active, allow_plain_text_pkce) VALUES (\'unbound512\', \'Unbound 512\', NULL, \'si.gzt.unbound512:/oauth/callback\', \'authorization_code refresh_token\', \'library.read library.publish\', TRUE, FALSE)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE idempotency_key');
        $this->addSql('DROP TABLE device_token');
        $this->addSql('DROP TABLE connected_device');
        $this->addSql('DROP TABLE oauth2_refresh_token');
        $this->addSql('DROP TABLE oauth2_authorization_code');
        $this->addSql('DROP TABLE oauth2_access_token');
        $this->addSql('DROP TABLE oauth2_client');
    }
}
