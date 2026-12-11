<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'News: moment of the last change of the visible content (for the public modified_at).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE news ADD content_changed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE news DROP content_changed_at');
    }
}
