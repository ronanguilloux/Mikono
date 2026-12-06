<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The volunteer portal: volunteers' own logins, the privacy-notice and
 * sensitive-data consent dates, and whether a stay is confirmed by UCESCO.
 * See ADR 0052.
 */
final class Version20261205153246 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add volunteer_account, volunteer consent dates and stay.confirmed_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE volunteer_account (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, profile_updated_at DATETIME NOT NULL, reviewed_at DATETIME DEFAULT NULL, volunteer_id INTEGER NOT NULL, CONSTRAINT FK_A3DE499C8EFAB6B1 FOREIGN KEY (volunteer_id) REFERENCES volunteer (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A3DE499C8EFAB6B1 ON volunteer_account (volunteer_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_volunteer_account_email ON volunteer_account (email)');
        $this->addSql('ALTER TABLE stay ADD COLUMN confirmed_at DATETIME DEFAULT NULL');
        // Every stay so far was entered by staff, so it counts as confirmed
        // from the day it was recorded.
        $this->addSql('UPDATE stay SET confirmed_at = created_at');
        $this->addSql('ALTER TABLE volunteer ADD COLUMN privacy_notice_acknowledged_at DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE volunteer ADD COLUMN sensitive_data_consent_at DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE volunteer_account');
        $this->addSql('ALTER TABLE stay DROP COLUMN confirmed_at');
        $this->addSql('ALTER TABLE volunteer DROP COLUMN privacy_notice_acknowledged_at');
        $this->addSql('ALTER TABLE volunteer DROP COLUMN sensitive_data_consent_at');
    }
}
