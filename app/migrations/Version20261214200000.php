<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO entries of the Lineage 2 rate group pages and the openings page: rate group code (T-122).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_entries ADD rate_group VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // The previous code cannot read entries with the page types "rate_group" and "new_servers".
        $this->addSql("DELETE FROM seo_entries WHERE page_type IN ('rate_group', 'new_servers')");
        $this->addSql('ALTER TABLE seo_entries DROP rate_group');
    }
}
