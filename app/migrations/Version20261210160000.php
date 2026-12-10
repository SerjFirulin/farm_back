<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Optional manual SEO of a news item; empty means generated.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE news ADD meta_title JSONB DEFAULT NULL, ADD meta_description JSONB DEFAULT NULL, ADD meta_keywords JSONB DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE news DROP meta_title, DROP meta_description, DROP meta_keywords');
    }
}
