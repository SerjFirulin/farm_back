<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO entries of chronicle pages: chronicle code, heading and plain text.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE seo_entries ADD chronicle VARCHAR(43) DEFAULT NULL, ADD text_title JSONB DEFAULT NULL, ADD text JSONB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // The previous code cannot read entries with the page type "chronicle".
        $this->addSql("DELETE FROM seo_entries WHERE page_type = 'chronicle'");
        $this->addSql('ALTER TABLE seo_entries DROP chronicle, DROP text_title, DROP text');
    }
}
