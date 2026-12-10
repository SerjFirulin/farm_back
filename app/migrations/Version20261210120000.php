<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sort mode of server groups: "upcoming" and "opened" are ordered by opening date.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE server_groups ADD sort_mode VARCHAR(32) DEFAULT 'created_at' NOT NULL");
        $this->addSql('ALTER TABLE server_groups ALTER sort_mode DROP DEFAULT');
        $this->addSql("UPDATE server_groups SET sort_mode = 'opening_date_asc' WHERE code = 'upcoming'");
        $this->addSql("UPDATE server_groups SET sort_mode = 'opening_date_desc' WHERE code = 'opened'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE server_groups DROP sort_mode');
    }
}
