<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211101000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Display mode of server groups: "list" (default) or "cards" with the full server description.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE server_groups ADD display_mode VARCHAR(32) DEFAULT 'list' NOT NULL");
        $this->addSql('ALTER TABLE server_groups ALTER display_mode DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE server_groups DROP display_mode');
    }
}
