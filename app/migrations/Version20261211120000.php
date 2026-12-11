<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Site settings: site-wide image for link previews in social networks and messengers.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings ADD og_image_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD CONSTRAINT FK_E9081F1F6EFCB8B8 FOREIGN KEY (og_image_id) REFERENCES media_files (id)');
        $this->addSql('CREATE INDEX IDX_E9081F1F6EFCB8B8 ON site_settings (og_image_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings DROP CONSTRAINT FK_E9081F1F6EFCB8B8');
        $this->addSql('DROP INDEX IDX_E9081F1F6EFCB8B8');
        $this->addSql('ALTER TABLE site_settings DROP og_image_id');
    }
}
